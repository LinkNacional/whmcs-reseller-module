<?php

namespace WHMCS\Module\Addon\rspanel\Admin;

/** Read-only setup assessment; never exchanges credentials or runs a sync. */
class SetupStatus
{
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