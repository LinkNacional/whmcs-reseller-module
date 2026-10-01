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
print "admin setup status: 16 cases passed\n";
