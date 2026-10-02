<?php

namespace WHMCS\Module\Addon\rspanel\Admin;

/** Read-only setup assessment; never exchanges credentials or runs a sync. */
class SetupStatus
{
    public static function cronIndicator($active)
    {
        $message = $active
            ? 'Four consecutive successful intervals match the configured schedule. This suggests automation is active; it does not verify the server cron configuration directly.'
            : 'Recurring sync not yet confirmed. Four consecutive successful intervals are needed to show an active schedule.';
        $icon = $active
            ? '<span class="rs-health-check" role="img" aria-label="Recurring sync observed"><i class="fa fa-check" aria-hidden="true"></i></span>'
            : '<span class="rs-health-pending" role="img" aria-label="Recurring sync not yet confirmed"><i class="fa fa-clock-o" aria-hidden="true"></i></span>';
        return '<div class="rs-health-indicator">' . $icon
            . '<details class="rs-health-help"><summary aria-label="About recurring sync status" title="About recurring sync status"><i class="fa fa-info-circle" aria-hidden="true"></i></summary>'
            . '<div class="rs-health-tooltip" role="note">' . $message . '</div></details></div>';
    }

    /** Four consecutive successful intervals are evidence of recurring sync, not proof of cron installation. */
    public static function cronEvidence(array $runs, $frequency, $now, $timezone = null)
    {
        $intervals = [
            '*/15 * * * *' => 900,
            '*/30 * * * *' => 1800,
            '0 * * * *' => 3600,
            '0 */2 * * *' => 7200,
            '0 */6 * * *' => 21600,
            '0 */12 * * *' => 43200,
            '0 0 * * *' => 86400,
        ];
        if (!isset($intervals[$frequency]) || count($runs) < 5) {
            return false;
        }
        try {
            $zone = new \DateTimeZone($timezone ?: date_default_timezone_get());
        } catch (\Exception $e) {
            return false;
        }
        $interval = $intervals[$frequency];
        $grace = max(120, min(300, (int) ($interval / 10)));
        $latest = (int) $runs[0]['date'];
        if ($latest > $now) {
            return false;
        }
        $boundaries = [];
        for ($i = 0; $i < 5; $i++) {
            if (self::syncResult($runs[$i]['date'], $runs[$i]['log'])['state'] !== 'completed') {
                return false;
            }
            $boundaries[$i] = self::scheduledStart((int) $runs[$i]['date'], $frequency, $zone, $grace);
            if ($boundaries[$i] === null) {
                return false;
            }
            if ($i > 0 && self::nextScheduledStart($boundaries[$i], $frequency, $zone) !== $boundaries[$i - 1]) {
                return false;
            }
        }
        return $now <= self::nextScheduledStart($boundaries[0], $frequency, $zone) + $grace;
    }

    private static function scheduledStart($timestamp, $frequency, \DateTimeZone $zone, $grace)
    {
        $minuteBoundary = (int) (floor($timestamp / 60) * 60);
        for ($candidate = $minuteBoundary; $candidate >= $timestamp - $grace; $candidate -= 60) {
            if (self::matchesCronClock($candidate, $frequency, $zone)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function nextScheduledStart($after, $frequency, \DateTimeZone $zone)
    {
        // Search elapsed minutes rather than adding fixed seconds: DST can make a day 23 or 25 hours.
        for ($candidate = $after + 60; $candidate <= $after + 26 * 3600; $candidate += 60) {
            if (self::matchesCronClock($candidate, $frequency, $zone)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function matchesCronClock($timestamp, $frequency, \DateTimeZone $zone)
    {
        $clock = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($zone);
        $minute = (int) $clock->format('i');
        $hour = (int) $clock->format('G');
        return ($frequency === '*/15 * * * *' && $minute % 15 === 0)
                || ($frequency === '*/30 * * * *' && $minute % 30 === 0)
                || ($frequency === '0 * * * *' && $minute === 0)
                || ($frequency === '0 */2 * * *' && $minute === 0 && $hour % 2 === 0)
                || ($frequency === '0 */6 * * *' && $minute === 0 && $hour % 6 === 0)
                || ($frequency === '0 */12 * * *' && $minute === 0 && $hour % 12 === 0)
                || ($frequency === '0 0 * * *' && $minute === 0 && $hour === 0);
    }

    public static function currenciesReady($selectedCount, $validRateCount, $usdBaseReady)
    {
        return $selectedCount > 0 && $selectedCount === $validRateCount && (bool) $usdBaseReady;
    }

    public static function statusMark($ready)
    {
        return $ready ? '<span class="rs-setup-check" role="img" aria-label="Completed" title="Completed"><i class="fa fa-check" aria-hidden="true"></i></span>' : '';
    }

    public static function syncResult($timestamp, $log)
    {
        if ((int) $timestamp <= 0) {
            return ['state' => 'never', 'date' => 0];
        }
        $failed = strpos($log, 'Config error.') !== false
            || strpos($log, 'Error occurred.') !== false
            || strpos($log, 'Sync finished.') === false;
        return ['state' => $failed ? 'failed' : 'completed', 'date' => (int) $timestamp];
    }

    public static function assess(array $data)
    {
        $group = !empty($data['group_exists']);
        $currencies = !empty($data['currencies_valid']);
        $pricing = isset($data['margin']) && $data['margin'] !== '' && is_numeric($data['margin']);
        $style = in_array(isset($data['style']) ? $data['style'] : '', ['dropdown', 'radio'], true);
        $catalog = $group && $currencies && $pricing && $style;
        $count = max(0, (int) (isset($data['product_count']) ? $data['product_count'] : 0));

        return [
            'api' => !empty($data['api_key']),
            'group' => $group,
            'pricing' => $pricing,
            'currencies' => $currencies,
            'style' => $style,
            'catalog' => $catalog,
            'imported' => $count > 0,
            'product_count' => $count,
            'last_sync' => max(0, (int) (isset($data['last_sync']) ? $data['last_sync'] : 0)),
        ];
    }
}