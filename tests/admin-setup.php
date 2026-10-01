<?php
// Synthetic status cases; no WHMCS or provider requests.
require __DIR__ . '/../lib/Admin/SetupStatus.php';
use WHMCS\Module\Addon\rspanel\Admin\SetupStatus;
function check($condition, $label) { if (!$condition) throw new RuntimeException($label); }
$empty = SetupStatus::assess([]);
check(!$empty['api'] && !$empty['catalog'] && !$empty['imported'] && $empty['product_count'] === 0, 'fresh install');
$partial = SetupStatus::assess(['api_key' => true, 'group_exists' => true, 'margin' => '0', 'currencies_valid' => false, 'style' => 'dropdown']);
check($partial['pricing'] && !$partial['catalog'] && !$partial['imported'], 'partial configuration');
$ready = SetupStatus::assess(['api_key' => true, 'group_exists' => true, 'margin' => '10', 'currencies_valid' => true, 'style' => 'radio', 'product_count' => 5, 'last_sync' => 123]);
check($ready['catalog'] && $ready['imported'] && $ready['product_count'] === 5 && $ready['last_sync'] === 123, 'existing catalog');
$missing = SetupStatus::assess(['api_key' => true, 'group_exists' => false, 'margin' => '10', 'currencies_valid' => true, 'style' => 'radio', 'product_count' => 5]);
check(!$missing['catalog'] && $missing['imported'], 'missing group despite existing products');
check(SetupStatus::syncResult(1790622933, '[2026-09-28 19:15:33] Sync finished. Time spent: 32s. Products created: 0. Products updated: 371.')['state'] === 'completed', 'completed cron uses sync log');
check(SetupStatus::syncResult(1790622933, '[2026-09-28 19:15:33] Config error. Please configure USD currency.')['state'] === 'failed', 'configuration error is not success');
check(SetupStatus::syncResult(0, '')['state'] === 'never', 'no sync history');
check(SetupStatus::syncResult(1790622933, 'Products data fetched (unchanged). Sync finished. Time spent: 1s.')['state'] === 'completed', 'unchanged successful sync');
check(SetupStatus::syncResult(1790622933, 'Unexpected termination')['state'] === 'failed', 'incomplete log is not success');
check(strpos(SetupStatus::statusMark(true), 'fa-check') !== false && strpos(SetupStatus::statusMark(true), 'Completed') !== false, 'completed action has labeled checkmark');
check(SetupStatus::statusMark(false) === '', 'incomplete action has no checkmark');
check(!SetupStatus::currenciesReady(2, 1, true), 'zero-rate selected currency is not ready');
check(SetupStatus::currenciesReady(2, 2, true), 'all selected rates valid');
check(!SetupStatus::currenciesReady(2, 2, false), 'USD base rate required');
check(!SetupStatus::currenciesReady(0, 0, true), 'at least one selected currency required');
check(SetupStatus::syncResult(1790622933, 'Config error. Please configure USD currency. Sync finished.')['state'] === 'failed', 'config error stays failed after finish marker');
$latest = strtotime('2026-10-01 15:15:30 UTC');
$runs = [];
for ($i = 0; $i < 5; $i++) $runs[] = ['date' => $latest - $i * 900, 'log' => 'Sync finished.'];
check(SetupStatus::cronEvidence($runs, '*/15 * * * *', $latest + 50, 'UTC'), 'four consecutive scheduled intervals indicate recurring sync');
check(!SetupStatus::cronEvidence(array_slice($runs, 0, 4), '*/15 * * * *', $latest + 50, 'UTC'), 'three intervals insufficient');
check(!SetupStatus::cronEvidence($runs, '*/15 * * * *', $latest + 2000, 'UTC'), 'stale sync is not active');
$gap = $runs; $gap[2]['date'] -= 300;
check(!SetupStatus::cronEvidence($gap, '*/15 * * * *', $latest + 50, 'UTC'), 'missed interval breaks evidence');
$failed = $runs; $failed[2]['log'] = 'Config error. Sync finished.';
check(!SetupStatus::cronEvidence($failed, '*/15 * * * *', $latest + 50, 'UTC'), 'failed sync breaks evidence');
check(!SetupStatus::cronEvidence($runs, 'not a schedule', $latest + 50, 'UTC'), 'unknown schedule not inferred');
$sixHour = [];
$sixHourLatest = strtotime('2026-10-01 18:00:30 UTC');
for ($i = 0; $i < 5; $i++) $sixHour[] = ['date' => $sixHourLatest - $i * 21600, 'log' => 'Sync finished.'];
check(SetupStatus::cronEvidence($sixHour, '0 */6 * * *', $sixHourLatest + 50, 'UTC'), 'six-hour runs aligned to wall clock');
$offSchedule = $sixHour;
foreach ($offSchedule as &$run) $run['date'] += 1800;
unset($run);
check(!SetupStatus::cronEvidence($offSchedule, '0 */6 * * *', $sixHourLatest + 1850, 'UTC'), 'off-clock six-hour runs are not cron evidence');
$zone = new DateTimeZone('America/New_York');
$daily = [];
$midnight = new DateTimeImmutable('2026-11-04 00:00:30', $zone);
for ($i = 0; $i < 5; $i++) $daily[] = ['date' => $midnight->modify('-' . $i . ' days')->getTimestamp(), 'log' => 'Sync finished.'];
check(SetupStatus::cronEvidence($daily, '0 0 * * *', $daily[0]['date'] + 50, 'America/New_York'), 'daily midnight cron survives DST transition');
$sixHourAcrossDst = [];
foreach (['2026-11-02 00:00:30', '2026-11-01 18:00:30', '2026-11-01 12:00:30', '2026-11-01 06:00:30', '2026-11-01 00:00:30'] as $wallTime) {
    $sixHourAcrossDst[] = ['date' => (new DateTimeImmutable($wallTime, $zone))->getTimestamp(), 'log' => 'Sync finished.'];
}
check(SetupStatus::cronEvidence($sixHourAcrossDst, '0 */6 * * *', $sixHourAcrossDst[0]['date'] + 50, 'America/New_York'), 'six-hour cron survives DST transition');
print "admin setup status: 26 cases passed\n";
