<?php
/**
 * ReliableSite Sync Cron
 *
 * Run this via a server cron job to perform automated product inventory sync.
 * Example cron entry (every 15 minutes):
 *   Replace with your actual WHMCS path, e.g.:
 *   /opt/alt/php83/usr/bin/php -q /home/whmcsdata/modules/addons/rspanel/crons/cron.php
 *
 * NOTE: Our API only updates stock data every 10-15 minutes. Running more
 * frequently than 15 minutes will not provide additional benefit and may
 * slow down your portal on smaller servers.
 */

// Block web-facing SAPIs — this script must only be run from the command line
$webSapis = ['apache2handler', 'litespeed', 'fpm-fcgi', 'mod_php'];
if (in_array(php_sapi_name(), $webSapis)) {
    http_response_code(403);
    exit("Access denied.\n");
}

define('ROOTDIR', dirname(__DIR__, 4));

if (!file_exists(ROOTDIR . '/init.php')) {
    echo "[ReliableSite Sync] ERROR: Could not find WHMCS init.php at " . ROOTDIR . "/init.php\n";
    exit(1);
}

require_once ROOTDIR . '/init.php';

use WHMCS\Database\Capsule;

// Load helper before checking lock so the helpers are available
require_once __DIR__ . '/../lib/helper.php';

// Verify the module is configured
$importPackageGroup = Capsule::table('mod_reliablesite_settings')
    ->where('key', 'import_package_group')
    ->value('value');

if (empty($importPackageGroup)) {
    echo "[ReliableSite Sync] SKIP: Module not configured. Please complete Import Product settings first.\n";
    exit(0);
}

// Acquire lock — throws if another sync is running (clears stale locks >30 min automatically)
try {
    rs_acquire_sync_lock();
} catch (Exception $e) {
    echo "[ReliableSite Sync] SKIP: " . $e->getMessage() . "\n";
    exit(0);
}

// Register shutdown to always release the lock
register_shutdown_function('rs_release_sync_lock');

// Run the sync
require_once __DIR__ . '/../lib/Inventory_Sync_Product.php';

$inventorySyncProduct = rs_getInventorySyncProductObj();
$log = $inventorySyncProduct->sync(false);

// Release lock on normal completion
rs_release_sync_lock();

echo "[ReliableSite Sync] Completed.\n";
echo $log;
