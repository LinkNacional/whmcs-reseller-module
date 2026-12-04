<?php
/**


* ReliableSite Dedicated Server Reseller Module for WHMCS
 *
 * @copyright ReliableSite.Net LLC
 */

/**
 * Load required libraries.
 */
require_once __DIR__ . '/lib/helper.php';
use WHMCS\Database\Capsule;
use WHMCS\Module\Addon\rspanel\Admin\AdminDispatcher;
use WHMCS\Module\Addon\rspanel\Client\ClientDispatcher;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

/**
 * Module configuration.
 *
 * @return array
 */
function rspanel_config()
{
    return [
        'name' => 'ReliableSite Dedicated Server Reseller',
        'description' => 'Reseller module to manage ReliableSite dedicated servers.',
        'author' => 'ReliableSite.Net LLC',
        'language' => 'english',
        'version' => '6.12',
        'fields' => [
            'apiKey' => [
                'FriendlyName' => 'API Key',
                'Type' => 'text',
                'Size' => '50',
                'Default' => '',
                'Description' => 'The API key is available within the dedicated server management interface.',
            ],
            'apiToken' => [
                'FriendlyName' => 'API Token',
                'Type' => 'textarea',
                'Default' => '',
                'ReadOnly' => true,
                'Description' => "This field will be pre-filled automatically by the module.",
            ],
            'apiTokenValidity' => [
                'FriendlyName' => 'API Token Validity',
                'Type' => 'text',
                'Size' => '50',
                'Default' => '',
                'Disabled' => true,
                'Description' => "This field will be pre-filled automatically by the module.",
            ],
        ]
    ];
}

/**
 * Module activation — creates required database tables.
 */
function rspanel_activate()
{
    // Create custom tables and schema required by your module
    try {
        if (!Capsule::schema()->hasTable('mod_reliablesite_orders')) {
            Capsule::schema()->create(
                'mod_reliablesite_orders',
                function ($table){
                    $table->increments('id');
                    $table->integer('hostingId');
                    $table->integer('addonId');
                    $table->integer('rsServerId');
                    $table->string('rsServerName');
                    $table->integer('rsUserId');
                    $table->string('rsUserName');
                    $table->timestamps();
                }
            );
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_customers')){
            Capsule::schema()->create(
                'mod_reliablesite_customers',
                function ($table){
                    $table->increments('id');
                    $table->integer('clientId');
                    $table->integer('rsUserId');
                    $table->string('rsUserName');
                    $table->timestamps();
                }
            );
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_settings')){
            Capsule::schema()->create(
                'mod_reliablesite_settings',
                function ($table){
                    $table->increments('id');
                    $table->string('key',100);
                    $table->text('value');
                    $table->timestamps();
                }
            );
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_sync')){
            Capsule::schema()->create('mod_reliablesite_sync', function ($table) {
                $table->increments('id');
                $table->integer('inventory_id');
                $table->integer('product_id');
                $table->integer('configoptions_group_id');
                $table->integer('last_sync');
                $table->boolean('skip_price_sync')->default(false);
                // Learned reseller pricing-feed configuration id (for Order API promo auto-apply).
                $table->integer('configuration_id')->nullable();
            });
        }
        else {
            if (!Capsule::schema()->hasColumn('mod_reliablesite_sync', 'skip_price_sync')) {
                Capsule::schema()->table('mod_reliablesite_sync', function ($table) {
                    $table->boolean('skip_price_sync')->default(false);
                });
            }
            if (!Capsule::schema()->hasColumn('mod_reliablesite_sync', 'configuration_id')) {
                Capsule::schema()->table('mod_reliablesite_sync', function ($table) {
                    $table->integer('configuration_id')->nullable();
                });
            }
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_sync_addongroups')){
            Capsule::schema()->create('mod_reliablesite_sync_addongroups', function ($table) {
                $table->increments('id');
                $table->integer('addon_group_id');
                $table->integer('configoption_id');
                $table->integer('whmcs_product_id');
            });
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_sync_addons')){
            Capsule::schema()->create('mod_reliablesite_sync_addons', function ($table) {
                $table->increments('id');
                $table->integer('inventory_addon_id');
                $table->integer('configoptionsub_id');
                $table->integer('whmcs_product_id');
            });
        }

        if (!Capsule::schema()->hasTable('mod_reliablesite_sync_logs')){
            Capsule::schema()->create('mod_reliablesite_sync_logs', function ($table) {
                $table->increments('id');
                $table->integer('date');
                $table->text('log');
            });
        }

        // Tracks Order API submissions per WHMCS service (distinct from
        // mod_reliablesite_orders, which records an assigned server).
        if (!Capsule::schema()->hasTable('mod_reliablesite_order_submissions')){
            Capsule::schema()->create('mod_reliablesite_order_submissions', function ($table) {
                $table->increments('id');
                $table->integer('hostingId');
                $table->string('idempotencyKey', 100);
                $table->integer('rsOrderId')->nullable();
                $table->integer('rsInvoiceId')->nullable();
                $table->string('rsProductIds')->nullable();
                $table->integer('rsProductId')->nullable();
                $table->string('paymentMethod', 100)->nullable();
                $table->string('billingCycle', 30)->nullable();
                $table->string('promoCode', 100)->nullable();
                $table->string('status', 20)->default('pending'); // pending | submitted | failed
                $table->text('lastError')->nullable();
                $table->boolean('replayed')->default(false);
                $table->timestamps();
                $table->index('hostingId');
                $table->unique('idempotencyKey');
            });
        }

        // Fixed-window counters for the public white-label chat endpoint.
        if (!Capsule::schema()->hasTable('mod_reliablesite_chat_limits')){
            Capsule::schema()->create('mod_reliablesite_chat_limits', function ($table) {
                $table->increments('id');
                $table->string('bucket', 64);
                $table->integer('window_start');
                $table->integer('hits')->default(0);
                $table->unique('bucket');
            });
        }

        // Insert the ReliableSite Sync Report email template
        $existingTemplate = Capsule::table('tblemailtemplates')
            ->where('name', 'ReliableSite Sync Report')
            ->first();
        if (!$existingTemplate) {
            Capsule::table('tblemailtemplates')->insert([
                'type' => 'admin',
                'name' => 'ReliableSite Sync Report',
                'subject' => 'ReliableSite Inventory Sync Report',
                'message' => '<p>Hello,</p>
<p>The scheduled ReliableSite product inventory sync has completed. See the full log below:</p>
<pre>{$sync_log}</pre>
<p>— ReliableSite Reseller Module</p>',
                'disabled' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return [
            // Supported values here include: success, error or info
            'status' => 'success',
            'description' => 'Module is activated successfully.',
        ];
    }
    catch (\Exception $e) {
        return [
            // Supported values here include: success, error or info
            'status' => "error",
            'description' => 'Unable to create table: ' . $e->getMessage(),
        ];
    }
}

/**
 * Module deactivation.
 */
function rspanel_deactivate()
{
    // Undo any database and schema modifications made by your module here
    try {
        // Remove the email template
        Capsule::table('tblemailtemplates')
            ->where('name', 'ReliableSite Sync Report')
            ->delete();

        return [
            // Supported values here include: success, error or info
            'status' => 'success',
            'description' => 'Addon deactivated successfully',
        ];
    } catch (\Exception $e) {
        return [
            // Supported values here include: success, error or info
            "status" => "error",
            "description" => "Unable to deactivate: {$e->getMessage()}",
        ];
    }
}

/**
 * Module upgrade handler.
 */
function rspanel_upgrade($vars)
{
    // Remove the stale AfterCronJob hook registration if it exists from a previous version.
    // This hook is no longer used — sync is now driven by the dedicated crons/cron.php script.
    try {
        Capsule::table('tblhooks')
            ->where('hook', 'AfterCronJob')
            ->where('module', 'rspanel')
            ->delete();
    } catch (\Exception $e) {
        // Non-fatal — hook may not exist in table
    }

    // Clean up stale settings from the old cron system
    try {
        Capsule::table('mod_reliablesite_settings')
            ->whereIn('key', ['import_cron_hour', 'import_cron_run_last_time', 'sync_cron_php_path'])
            ->delete();
    } catch (\Exception $e) {
        // Non-fatal
    }

    try {
        if (Capsule::schema()->hasTable('mod_reliablesite_sync')
            && !Capsule::schema()->hasColumn('mod_reliablesite_sync', 'skip_price_sync')) {
            Capsule::schema()->table('mod_reliablesite_sync', function ($table) {
                $table->boolean('skip_price_sync')->default(false);
            });
        }
    } catch (\Exception $e) {
        // Non-fatal
    }

    // v6.2 — Order API support: learned reseller configuration id for promo auto-apply.
    try {
        if (Capsule::schema()->hasTable('mod_reliablesite_sync')
            && !Capsule::schema()->hasColumn('mod_reliablesite_sync', 'configuration_id')) {
            Capsule::schema()->table('mod_reliablesite_sync', function ($table) {
                $table->integer('configuration_id')->nullable();
            });
        }
    } catch (\Exception $e) {
        // Non-fatal
    }

    // v6.2 — Order API support: submission tracking table.
    try {
        if (!Capsule::schema()->hasTable('mod_reliablesite_order_submissions')) {
            Capsule::schema()->create('mod_reliablesite_order_submissions', function ($table) {
                $table->increments('id');
                $table->integer('hostingId');
                $table->string('idempotencyKey', 100);
                $table->integer('rsOrderId')->nullable();
                $table->integer('rsInvoiceId')->nullable();
                $table->string('rsProductIds')->nullable();
                $table->integer('rsProductId')->nullable();
                $table->string('paymentMethod', 100)->nullable();
                $table->string('billingCycle', 30)->nullable();
                $table->string('promoCode', 100)->nullable();
                $table->string('status', 20)->default('pending');
                $table->text('lastError')->nullable();
                $table->boolean('replayed')->default(false);
                $table->timestamps();
                $table->index('hostingId');
                $table->unique('idempotencyKey');
            });
        }
    } catch (\Exception $e) {
        // Non-fatal
    }

    // v6.7 — white-label sales assistant: rate-limit counters for the public endpoint.
    try {
        if (!Capsule::schema()->hasTable('mod_reliablesite_chat_limits')) {
            Capsule::schema()->create('mod_reliablesite_chat_limits', function ($table) {
                $table->increments('id');
                $table->string('bucket', 64);
                $table->integer('window_start');
                $table->integer('hits')->default(0);
                $table->unique('bucket');
            });
        }
    } catch (\Exception $e) {
        // Non-fatal
    }
}

/**
 * Admin area request dispatcher.
 */
function rspanel_output($vars)
{
    // possible way of handling this using a very basic dispatcher implementation.

    $action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
    $rsid = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : '';

    $vars['rsid'] = $rsid;

    $rsMutatingAdmin = array('addcustomer','updatecustomer','deletecustomer','assigncustomer','unassigncustomer','assignserver','unassignserver','addnullroute','removenullroute','installos','cancelinstallos','dopoweron','dopoweroff','enablekvm','disablekvm','setmacaddress','updatebackupstorage','setreversedns','assignddosip','removeddosip','saveimportproductsetting','createorder','savebrianchatsetting','brianchat');
    if (in_array($action, $rsMutatingAdmin, true) && !rs_csrf_valid()) {
        rs_csrf_fail_json();
    }

    if($action == 'addcustomer'){
        rspanel_add_customer();
    }
    else if($action == 'updatecustomer'){
        rspanel_update_customer();
    }
    else if($action == 'deletecustomer'){
        rspanel_delete_customer();
    }
    else if($action == 'assigncustomer'){
        rspanel_assign_customer();
    }
    else if($action == 'unassigncustomer'){
        rspanel_unassign_customer();
    }
    else if($action == 'assignserver'){
        rspanel_assign_server();
    }
    else if($action == 'unassignserver'){
        rspanel_unassign_server($vars);
    }
    else if($action == 'addnullroute'){
        rspanel_add_nullroute();
    }
    else if($action == 'removenullroute'){
        rspanel_remove_nullroute();
    }
    elseif($action == 'installos'){
        rspanel_installos($vars);
    }
    else if($action == 'cancelinstallos'){
        rspanel_cancelinstallos($vars);
    }
    else if($action == 'getpartitioningschemes'){
        rspanel_getpartitioningschemes($vars);
    }
    else if($action == 'dopoweron'){
        rspanel_dopoweron($vars);
    }
    else if($action == 'dopoweroff'){
        rspanel_dopoweroff($vars);
    }
    else if($action == 'enablekvm'){
        rspanel_enablekvm($vars);
    }
    else if($action == 'disablekvm'){
        rspanel_disablekvm($vars);
    }
    else if($action == 'setmacaddress'){
        rspanel_setmacaddress($vars);
    }
    else if($action == 'updatebackupstorage'){
        rspanel_updatebackupstorage($vars);
    }
    else if($action == 'getreversedns'){
        rspanel_getreversedns($vars);
    }
    else if($action == 'setreversedns'){
        rspanel_setreversedns($vars);
    }
    else if($action == 'assignddosip'){
        rspanel_assignddosip($vars);
    }
    else if($action == 'removeddosip'){
        rspanel_removeddosip($vars);
    }
    else if($action == 'getblockips'){
        rspanel_getblockips($vars);
    }
    else if($action == 'saveimportproductsetting'){
        rspanel_saveimportproductsetting($vars);
    }
    else if($action == 'createorder'){
        rspanel_create_order();
    }
    else if($action == 'getpaymentmethods'){
        rspanel_get_payment_methods();
    }
    else if($action == 'getresellerpromos'){
        rspanel_get_reseller_promos();
    }
    else if($action == 'brianchat'){
        rspanel_brian_chat();
    }
    else if($action == 'savebrianchatsetting'){
        rspanel_save_brianchat_setting();
    }
    else{
        echo rs_csrf_admin_script();
        $dispatcher = new AdminDispatcher();
        $response = $dispatcher->dispatch($action, $vars);
        echo $response;
    }
}

/**
 * JSON proxy for the Brian AI web chat. Keeps the reseller API key server-side:
 * the browser posts {message, sessionId, assignmentId} here, and this forwards to
 * the Brian endpoint via BrianAPI, echoing back the normalized reply.
 */
function rspanel_brian_chat()
{
    header('Content-Type: application/json');

    $message = isset($_POST['message']) ? trim($_POST['message']) : '';
    $sessionId = isset($_POST['sessionId']) ? trim($_POST['sessionId']) : '';
    $assignmentId = isset($_POST['assignmentId']) ? trim($_POST['assignmentId']) : '';

    if ($message === '') {
        echo json_encode(['success' => false, 'errors' => ['Please enter a message.']]);
        exit();
    }
    if (mb_strlen($message) > 2000) {
        echo json_encode(['success' => false, 'errors' => ['Message must be 2000 characters or fewer.']]);
        exit();
    }

    // On the first turn (no session yet) mint our own structured session id that
    // encodes the source (WHMCS admin) and installation URL, so the Brian
    // dashboard can see where the conversation came from. Subsequent turns echo
    // this id straight back to preserve conversation history.
    if ($sessionId === '') {
        $sessionId = rs_brian_generate_session_id('admin');
    }

    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

    $api = rs_getBrianAPIObj();
    $result = $api->sendMessage($message, $sessionId, $assignmentId, $clientIp);

    echo json_encode($result);
    exit();
}

/**
 * Emit a JSON response for the public chat endpoint and stop.
 *
 * @param int   $status  HTTP status code.
 * @param array $payload Response body.
 */
function rspanel_chat_json($status, array $payload)
{
    http_response_code((int) $status);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit();
}

/**
 * Public JSON endpoint: POST index.php?m=rspanel&action=chat
 *
 * The reseller's own website posts {message, sessionId?, assignmentId?, email?} here
 * and gets back the branded assistant's reply. Everything sensitive is added on this
 * side: the reseller API key never reaches the browser, and billingBaseUrl is taken
 * from the WHMCS System URL rather than the request, so a caller cannot make Brian
 * quote a third party's catalog.
 *
 * Brian answers from this install's own `action=pricing` / `action=currencies` feeds,
 * which only publish in-stock synced products — so the assistant cannot recommend
 * hardware the reseller can't sell.
 *
 * Protection is an origin allowlist (browsers) plus a per-IP fixed-window rate limit
 * and an optional install-wide daily cap (everything else). Configured on the admin
 * Brian AI tab.
 */
function rspanel_brian_whitelabel_chat()
{
    $settings = rs_brian_chat_settings();
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim($_SERVER['HTTP_ORIGIN']) : '';

    // A request with no Origin is not a browser cross-site call (server-side proxy,
    // curl, mobile app), so CORS has nothing to say about it — the rate limiter is
    // what governs those. Only ever echo back an origin we explicitly allow.
    $originAllowed = ($origin === '') || rs_brian_chat_origin_allowed($origin, $settings['allowed_origins']);

    header('Vary: Origin');
    if ($origin !== '' && $originAllowed) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code($originAllowed ? 204 : 403);
        exit();
    }

    if (!$settings['enabled']) {
        rspanel_chat_json(403, ['success' => false, 'errors' => ['The sales assistant is not enabled on this store.']]);
    }

    if (!$originAllowed) {
        rspanel_chat_json(403, ['success' => false, 'errors' => ['This site is not authorised to use the sales assistant.']]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST, OPTIONS');
        rspanel_chat_json(405, ['success' => false, 'errors' => ['Use POST to send a message.']]);
    }

    // Accept a JSON body (preferred) or a classic form post.
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
    if (strpos($contentType, 'application/json') !== false) {
        $decoded = json_decode(file_get_contents('php://input'), true);
        $input = is_array($decoded) ? $decoded : [];
    } else {
        $input = $_POST;
    }

    $message = isset($input['message']) && is_string($input['message']) ? trim($input['message']) : '';
    $sessionId = isset($input['sessionId']) && is_string($input['sessionId']) ? trim($input['sessionId']) : '';
    $assignmentId = isset($input['assignmentId']) && is_string($input['assignmentId']) ? trim($input['assignmentId']) : '';
    $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';

    if ($message === '') {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Please enter a message.']]);
    }
    if (mb_strlen($message) > 2000) {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Message must be 2000 characters or fewer.']]);
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Please provide a valid email address.']]);
    }

    // A form-encoded post can carry bytes that are not valid UTF-8 (a latin-1 page, say).
    // json_encode() cannot represent those, so catch them here instead of letting an
    // empty request body reach the API.
    if (!mb_check_encoding($message, 'UTF-8')) {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Your message contained characters that could not be processed.']]);
    }

    // Ids are echoed straight back to the API, so keep them to the shapes it issues.
    if ($sessionId !== '' && !preg_match('/^[A-Za-z0-9._-]{1,128}$/', $sessionId)) {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Invalid sessionId.']]);
    }
    if ($assignmentId !== '' && !preg_match('/^[A-Za-z0-9._-]{1,128}$/', $assignmentId)) {
        rspanel_chat_json(400, ['success' => false, 'errors' => ['Invalid assignmentId.']]);
    }

    $clientIp = rs_brian_chat_client_ip($settings['trust_proxy']);

    $limit = rs_brian_chat_rate_check('ip:' . $clientIp, $settings['rate_limit'], $settings['rate_window']);
    if (!$limit['allowed']) {
        header('Retry-After: ' . $limit['retryAfter']);
        rspanel_chat_json(429, [
            'success'    => false,
            'errors'     => ['You have sent too many messages. Please wait a moment and try again.'],
            'retryAfter' => $limit['retryAfter'],
        ]);
    }

    if ($settings['daily_cap'] > 0) {
        $capped = rs_brian_chat_rate_check('install:daily', $settings['daily_cap'], 86400);
        if (!$capped['allowed']) {
            header('Retry-After: ' . $capped['retryAfter']);
            rspanel_chat_json(429, [
                'success'    => false,
                'errors'     => ['The sales assistant is temporarily unavailable. Please try again later.'],
                'retryAfter' => $capped['retryAfter'],
            ]);
        }
    }

    // On the first turn mint a structured session id that encodes the source surface
    // and this install's host, so the Brian dashboard can attribute the conversation.
    // Later turns echo the id back, which is what preserves history.
    if ($sessionId === '') {
        $sessionId = rs_brian_generate_session_id('wl');
    }

    $reseller = rs_brian_chat_reseller_block($settings);
    $api = rs_getBrianAPIObj();

    // Configuration problems are the reseller's to fix, not the visitor's to read about.
    // Catch them here so they land in the activity log instead of in a chat bubble.
    $configError = '';
    $urlProblem = rs_brian_chat_billing_url_problem($reseller['billingBaseUrl']);
    if ($urlProblem !== '') {
        $configError = $urlProblem;
    } elseif ($reseller['companyName'] === '' || $reseller['agentName'] === '') {
        $configError = 'the assistant name and company name must be set on the Brian AI tab';
    } elseif ($api->getErrors()) {
        $configError = implode(' ', $api->getErrors());
    }

    if ($configError !== '') {
        logActivity('ReliableSite: Sales assistant request rejected — ' . $configError . '.');
        rspanel_chat_json(503, ['success' => false, 'errors' => [rs_brian_chat_visitor_error(503)]]);
    }

    $result = $api->sendWhitelabelMessage($message, $reseller, $sessionId, $assignmentId, $email, $clientIp);

    if (empty($result['success'])) {
        // Never relay the upstream text: it names the ReliableSite agent and, on an auth
        // failure, tells the reader to go check an API key. Neither belongs on a
        // reseller's storefront. The full detail is already in the module log.
        $status = rs_brian_chat_error_status((int) $result['httpCode']);
        logActivity('ReliableSite: Sales assistant upstream failure (HTTP ' . (int) $result['httpCode'] . '): '
            . implode(' ', (array) $result['errors']));

        rspanel_chat_json($status, ['success' => false, 'errors' => [rs_brian_chat_visitor_error($status)]]);
    }

    // Deliberately narrower than the internal admin proxy: only what a public caller
    // needs to render the reply and continue the conversation.
    rspanel_chat_json(200, [
        'success'      => true,
        'response'     => $result['response'],
        'sessionId'    => $result['sessionId'],
        'assignmentId' => $result['assignmentId'],
    ]);
}

/**
 * Save the white-label sales assistant settings from the admin Brian AI tab.
 * Fails closed: enabling the endpoint requires a complete, valid configuration.
 */
function rspanel_save_brianchat_setting()
{
    $success = 0;
    $errors = [];

    try {
        $enabled = (isset($_POST['chat_enabled']) && $_POST['chat_enabled'] === '1') ? '1' : '0';
        $agentName = isset($_POST['chat_agent_name']) ? trim($_POST['chat_agent_name']) : '';
        $companyName = isset($_POST['chat_company_name']) ? trim($_POST['chat_company_name']) : '';
        $currency = isset($_POST['chat_currency']) ? trim($_POST['chat_currency']) : '';
        $originsRaw = isset($_POST['chat_allowed_origins']) ? trim($_POST['chat_allowed_origins']) : '';
        $rateLimit = isset($_POST['chat_rate_limit']) ? (int) $_POST['chat_rate_limit'] : 20;
        $rateWindow = isset($_POST['chat_rate_window']) ? (int) $_POST['chat_rate_window'] : 600;
        $dailyCap = isset($_POST['chat_daily_cap']) ? (int) $_POST['chat_daily_cap'] : 0;
        $trustProxy = (isset($_POST['chat_trust_proxy']) && $_POST['chat_trust_proxy'] === '1') ? '1' : '0';

        if ($agentName === '' || mb_strlen($agentName) > 50) {
            $errors[] = 'Please enter an assistant name of 50 characters or fewer.';
        }
        if ($companyName === '' || mb_strlen($companyName) > 100) {
            $errors[] = 'Please enter a company name of 100 characters or fewer.';
        }
        if ($currency !== '' && !Capsule::table('tblcurrencies')->where('code', $currency)->exists()) {
            $errors[] = 'Please select a currency configured in this WHMCS install.';
        }

        $origins = rs_brian_chat_parse_origins($originsRaw);
        if ($originsRaw !== '' && empty($origins)) {
            $errors[] = 'No valid websites could be read from the allowed websites list.';
        }
        if ($enabled === '1' && empty($origins)) {
            $errors[] = 'Add at least one allowed website before enabling the sales assistant.';
        }

        if ($rateLimit < 1 || $rateLimit > 1000) {
            $errors[] = 'Messages per visitor must be between 1 and 1000.';
        }
        if ($rateWindow < 60 || $rateWindow > 86400) {
            $errors[] = 'The rate limit window must be between 60 and 86400 seconds.';
        }
        if ($dailyCap < 0 || $dailyCap > 100000) {
            $errors[] = 'The daily message cap must be between 0 and 100000.';
        }

        // Brian only reads catalogs over public HTTPS, so a non-HTTPS System URL means
        // replies would come back with no prices and no purchase links.
        $urlProblem = rs_brian_chat_billing_url_problem(rs_brian_chat_billing_base_url());
        if ($enabled === '1' && $urlProblem !== '') {
            $errors[] = 'The sales assistant cannot be enabled because ' . $urlProblem . '.';
        }

        if (empty($errors)) {
            rsSaveSettings('chat_enabled', $enabled);
            rsSaveSettings('chat_agent_name', $agentName);
            rsSaveSettings('chat_company_name', $companyName);
            rsSaveSettings('chat_currency', $currency);
            rsSaveSettings('chat_allowed_origins', implode("\n", $origins));
            rsSaveSettings('chat_rate_limit', $rateLimit);
            rsSaveSettings('chat_rate_window', $rateWindow);
            rsSaveSettings('chat_daily_cap', $dailyCap);
            rsSaveSettings('chat_trust_proxy', $trustProxy);

            $success = 1;
        }
    } catch (Exception $e) {
        logActivity("ReliableSite: Error saving sales assistant settings {$e->getMessage()}");
        $errors[] = 'An error occurred while saving. Please try again.';
    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

function rspanel_add_customer(){
    $success = 0;
    $errors = [];
    $username = isset($_POST['username']) ? $_POST['username'] : '';
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if(!$username){
       $errors[] = "Please enter username";
    }
    else if(strlen($username) < 5){
        $errors[] = "Username should minimum 5 charaters";
    }

    if(!$email){
       $errors[] = "Please enter email";
    }

    if(!$password){
        $errors[] = "Please enter password";
    }
    else if(strlen($password) < 5){
        $errors[] = "Password should minimum 5 charaters";
    }

    if(empty($errors)){

        $rsAPIObj = rs_getAPIObj();
        $addCustomerResp = $rsAPIObj->addCustomer($username, $email, $password);

        if($addCustomerResp['success'] == true){
            $success = true;
        }
        else{
            $errors = $addCustomerResp['errors'];
        }

    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

function rspanel_update_customer(){
    $success = 0;
    $errors = [];

    $username = isset($_POST['username']) ? $_POST['username'] : '';
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    $rsAPIObj = rs_getAPIObj();
    $updateCustomerResp = $rsAPIObj->updateCustomer($username, $email, $password);

    if($updateCustomerResp['success'] == true){
        $success = true;
    }
    else{
        $errors = $updateCustomerResp['errors'];
    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

function rspanel_delete_customer(){
    $success = 0;
    $errors = [];
    $rsUserId = isset($_POST['rsUserId']) ? $_POST['rsUserId'] : '';
    $rsUsername = isset($_POST['rsUsername']) ? $_POST['rsUsername'] : '';

    $rsAPIObj = rs_getAPIObj();
    $deleteCustomerResp = $rsAPIObj->deleteCustomer($rsUsername);

    if($deleteCustomerResp['success'] == true){
        $success = true;

        //delete if assigned
        Capsule::table('mod_reliablesite_customers')
        ->where('rsUserId', $rsUserId)
        ->delete();
    }
    else{
        $errors = $deleteCustomerResp['errors'];
    }



    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

function rspanel_assign_customer(){
    $success = 0;
    $errors = [];

    $rsUserName = isset($_POST['rsUserName']) ? $_POST['rsUserName'] : '';
    $rsUserId = isset($_POST['rsUserId']) ? $_POST['rsUserId'] : '';
    $clientId = isset($_POST['clientId']) ? $_POST['clientId'] : '';

    if(empty($rsUserId)){
        $errors[] = "User Id is required";
    }

    if(empty($rsUserName)){
        $errors[] = "User name is required";
    }

    if(empty($clientId)){
        $errors[] = "Please select customer";
    }

    if(empty($errors)){
        //check if already assigned
        $customer = Capsule::table("mod_reliablesite_customers")
            ->select('id')
            ->where('rsUserId', $rsUserId)
            ->orWhere('clientId', $clientId)
            ->first();

        if($customer){
            $errors[] = "Customer is already assigned for this user";
        }
        else{
           //insert
            try{

                Capsule::connection()->table('mod_reliablesite_customers')->insert(array(
                        'clientId' => $clientId,
                        'rsUserId' => $rsUserId,
                        'rsUserName' => $rsUserName,
                        'created_at' => date('Y-m-d H:m:i'),
                        'updated_at' => date('Y-m-d H:m:i')
                    )
                );
                $success = true;
            }
            catch (Exception $e){
               $errors[] = $e->getMessage();
            }
        }

    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

function rspanel_unassign_customer(){
    try{
        $success = 0;
        $errors = [];
        $rsUserId = isset($_POST['rsUserId']) ? $_POST['rsUserId'] : '';
        if(!empty($rsUserId)){


            $success = true;

            //delete if assigned
            Capsule::table('mod_reliablesite_customers')
            ->where('rsUserId', $rsUserId)
            ->delete();


        }
        else{
            $errors[] = "Invalid user id";
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Assin server {$e->getMessage()} ");
    }
}

function rspanel_assign_server(){
    try{
        $success = 0;
        $errors = [];
        $hostingId = isset($_POST['hostingId']) ? $_POST['hostingId'] : 0;
        $serverId = isset($_POST['serverId']) ? $_POST['serverId'] : '';


        if(!$hostingId){
           $errors[] = "Please select order";
        }

        if(!$serverId){
            $errors[] = "Please select server";
        }

        if(empty($errors)){

            $hosting = \WHMCS\Service\Service::find($hostingId);

            if($hosting && $hosting->product->module == 'autorelease'){



                $clientId = $hosting->client->id;

                // Ensure a ReliableSite customer exists for this client, creating
                // one automatically when none is mapped yet.
                $ensureCustomer = rs_ensureResellerCustomer($clientId);

                if($ensureCustomer['success'] == true){

                    $client = (object) [
                        'rsUserId' => $ensureCustomer['rsUserId'],
                        'rsUserName' => $ensureCustomer['rsUserName'],
                    ];

                    //check if already assigned
                    $order = Capsule::table("mod_reliablesite_orders")
                        ->select('id','rsServerId')
                        ->where('hostingId', $hostingId)
                        ->first();

                    if($order){
                        $errors[] = "Server is already assigned for this service";
                    }
                    else{

                        $rsAPIObj = rs_getAPIObj();
                        //get server details
                        $serverDetailsResp = $rsAPIObj->getServerDetails($serverId);


                        if($serverDetailsResp['success'] == true){

                            /*get reseller details to get username. if user is not assigned to the user then it is assigned to reseller user */
                            $getProfileResp = $rsAPIObj->GetProfile();


                            if( $getProfileResp['success']== true){
                                $resellerUsername = $getProfileResp['data']['userName'];
                                /*assign to customer if server is not assigned to customer*/
                                $assignedSucees = false;

                                if(empty($serverDetailsResp['data']['server']['user']) || $serverDetailsResp['data']['server']['user'] == $resellerUsername){
                                    $assignServerResp = $rsAPIObj->assignServer($client->rsUserName, $serverId);

                                    if($assignServerResp['success'] == true){
                                        $assignedSucees = true;
                                    }
                                    else{
                                        $errors = $assignServerResp['errors'];
                                    }
                                }
                                else if($serverDetailsResp['data']['server']['user'] == $client->rsUserName){
                                    /*if server already assigned to customer then check assigned customer is belongs to this order*/
                                    $assignedSucees = true;

                                }
                                else{
                                    $errors[] = "This order is not associated to the customer you are trying to assign to.";
                                }

                                if($assignedSucees == true){
                                    $success = true;

                                    $serverName = $serverDetailsResp['data']['server']['serverLabel'];
                                    //insert
                                    Capsule::connection()->table('mod_reliablesite_orders')->insert(array(
                                        'hostingId' => $hostingId,
                                        'addonId' => 0,
                                        'rsServerId' => $serverId,
                                        'rsServerName' => $serverName,
                                        'rsUserId' => $client->rsUserId,
                                        'rsUserName' => $client->rsUserName,
                                        'created_at' => date('Y-m-d H:m:i'),
                                        'updated_at' => date('Y-m-d H:m:i')
                                        )
                                    );

                                    // Activate the WHMCS service so the customer can
                                    // manage the server from the client area (the
                                    // "Manage Server" button requires Active status).
                                    Capsule::table('tblhosting')
                                        ->where('id', $hostingId)
                                        ->update(['domainstatus' => 'Active']);
                                }
                            }
                            else{
                                $errors = $getProfileResp['errors'];
                            }

                        }
                        else{
                            $errors = $serverDetailsResp['errors'];
                        }
                    }
                }
                else{
                    $errors = $ensureCustomer['errors'];
                }
            }
            else{
                $errors[] = "Invalid service Id";
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Assin server {$e->getMessage()} ");
    }
}

function rspanel_unassign_server($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        if(!empty($rsServerId)){
            //unassign call
            $rsAPIObj = rs_getAPIObj();
            $unassignServerResp = $rsAPIObj->unassignServer($rsServerId);

            if($unassignServerResp['success'] == true){


                $success = true;

                //delete if unassigned
                Capsule::table('mod_reliablesite_orders')
                ->where('rsServerId', $rsServerId)
                ->delete();

            }
            else{
                $errors = $unassignServerResp['errors'];
            }
        }
        else{
            $errors[] = "Invalid server id";
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Assin server {$e->getMessage()} ");
    }
}

function  rspanel_add_nullroute(){
    try{
        $success = 0;
        $errors = [];
        $ipAddress = isset($_POST['ipAddress']) ? $_POST['ipAddress'] : '';
        $removeTime = isset($_POST['removeTime']) ? $_POST['removeTime'] : '';
        $removeTimeType = isset($_POST['removeTimeType']) ? $_POST['removeTimeType'] : '';
        $resellerLock = isset($_POST['resellerLock']) ? $_POST['resellerLock'] : '';

        if(empty($ipAddress)){
            $errors[] = 'The NullRouteIP field is required';
        }

        if(empty($removeTime) || !is_numeric($removeTime) || $removeTime < 0 ){
            $errors[] = 'Please add valid time';
        }

        if(empty($removeTimeType)){
            $errors[] = 'Please select time type';
        }

        if(empty($resellerLock)){
            $errors[] = 'Please select customer remove?';
        }

        if(empty($errors)){
            $str = "+ {$removeTime} {$removeTimeType}";

            $scheduledRemove = date("c", strtotime($str)); /* C - ISO 8601 date Ex.2004-02-12T15:19:21+00:00*/

            $rsAPIObj = rs_getAPIObj();
            $addNullRouteResp = $rsAPIObj->AddNullRoute($ipAddress, $scheduledRemove, $resellerLock);

            if($addNullRouteResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $addNullRouteResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Remove Null route {$e->getMessage()} ");
    }
}

function  rspanel_remove_nullroute(){
    try{
        $success = 0;
        $errors = [];
        $ip = isset($_POST['ip']) ? $_POST['ip'] : '';

        $rsAPIObj = rs_getAPIObj();
        $removeNullRouteResp = $rsAPIObj->RemoveNullRoute($ip);

        if($removeNullRouteResp['success'] == true){
            $success = true;
        }
        else{
            $errors = $removeNullRouteResp['errors'];
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Remove Null route {$e->getMessage()} ");
    }
}

/**
 * Admin area sidebar.
 */
function rspanel_sidebar($vars)
{
    // Get common module parameters
    $modulelink = $vars['modulelink'];
    $version = $vars['version'];

    $sidebar = '<a href="'.$modulelink.'">ReliableSite Server ('.$version.')</a>';
    return $sidebar;
}

/**
 * Client area request dispatcher.
 */
function rspanel_clientarea($vars)
{
    $action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';

    // Public widget redirect — maps API product ID to WHMCS cart URL
    if ($action === 'widget') {
        $apiProductId = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
        if ($apiProductId > 0) {
            $mapping = Capsule::table('mod_reliablesite_sync')
                ->where('inventory_id', $apiProductId)
                ->first();
            if ($mapping) {
                $whmcsProductId = $mapping->product_id;
                $redirectUrl = 'cart.php?a=add&pid=' . $whmcsProductId;
                $currencyId = isset($_REQUEST['currency']) ? (int)$_REQUEST['currency'] : 0;
                if ($currencyId > 0) {
                    $redirectUrl .= '&currency=' . $currencyId;
                }
                header('Location: ' . $redirectUrl);
                exit;
            }
        }
        // Invalid or missing ID — show error page
        return array(
            'pagetitle' => 'Product Not Found',
            'breadcrumb' => array(),
            'templatefile' => 'noaccess',
            'requirelogin' => false,
            'vars' => array(
                'error' => 'The requested product was not found.',
            ),
        );
    }

    // Public endpoint — returns all WHMCS currency conversion rates for external widget
    if ($action === 'currencies') {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        header('Content-Type: application/json');

        try {
            $currenciesResponse = localAPI('GetCurrencies', []);

            if ($currenciesResponse['result'] !== 'success') {
                echo json_encode(array('success' => 0, 'errors' => array('Unable to retrieve currencies.')));
                exit;
            }

            $currencies = array();
            foreach ($currenciesResponse['currencies']['currency'] as $currency) {
                $currencies[] = array(
                    'id' => (int)$currency['id'],
                    'code' => $currency['code'],
                    'prefix' => $currency['prefix'],
                    'suffix' => $currency['suffix'],
                    'rate' => (float)$currency['rate'],
                );
            }

            echo json_encode(array('success' => 1, 'currencies' => $currencies));
            exit;
        } catch (Exception $e) {
            logActivity("ReliableSite: Error fetching currencies: {$e->getMessage()}");
            echo json_encode(array('success' => 0, 'errors' => array('An error occurred while retrieving currencies.')));
            exit;
        }
    }

    // Public endpoint — returns current WHMCS pricing for each synced in-stock item
    // so the reseller portal can surface or override per-product prices.
    if ($action === 'pricing') {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }

        header('Content-Type: application/json');

        try {
            $rows = Capsule::table('mod_reliablesite_sync as s')
                ->join('tblproducts as p', 'p.id', '=', 's.product_id')
                ->leftJoin('tblpricing as pr', function ($j) {
                    $j->on('pr.relid', '=', 's.product_id')->where('pr.type', '=', 'product');
                })
                ->where('p.qty', '>', 0)
                ->select(
                    's.inventory_id', 's.product_id', 's.skip_price_sync',
                    'p.qty', 'p.name',
                    'pr.currency', 'pr.monthly', 'pr.quarterly',
                    'pr.semiannually', 'pr.annually', 'pr.biennially'
                )
                ->get();

            $items = array();
            foreach ($rows as $r) {
                $key = (int)$r->inventory_id;
                if (!isset($items[$key])) {
                    $items[$key] = array(
                        'inventory_id'     => (int)$r->inventory_id,
                        'whmcs_product_id' => (int)$r->product_id,
                        'name'             => $r->name,
                        'stock'            => (int)$r->qty,
                        'skip_price_sync'  => (bool)$r->skip_price_sync,
                        'pricing'          => array(),
                    );
                }
                if ($r->currency !== null) {
                    $items[$key]['pricing'][] = array(
                        'currency_id'  => (int)$r->currency,
                        'monthly'      => (float)$r->monthly,
                        'quarterly'    => (float)$r->quarterly,
                        'semiannually' => (float)$r->semiannually,
                        'annually'     => (float)$r->annually,
                        'biennially'   => (float)$r->biennially,
                    );
                }
            }

            echo json_encode(array('success' => 1, 'items' => array_values($items)));
            exit;
        } catch (Exception $e) {
            logActivity("ReliableSite: Error fetching pricing: {$e->getMessage()}");
            echo json_encode(array('success' => 0, 'errors' => array('An error occurred while retrieving pricing.')));
            exit;
        }
    }

    // Public endpoint — white-label sales assistant. The reseller's own site posts a
    // visitor message here and this forwards it to Brian's white-label chat with the
    // reseller API key attached server-side. See rspanel_brian_whitelabel_chat().
    if ($action === 'chat') {
        rspanel_brian_whitelabel_chat();
    }

    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');

    $rsMutatingClient = array('installos','cancelinstallos','dopoweron','dopoweroff','enablekvm','disablekvm','setmacaddress','updatebackupstorage','setreversedns','assignddosip','removeddosip','getserverpassword','getkvmpassword');
    if (in_array($action, $rsMutatingClient, true) && !rs_csrf_valid()) {
        rs_csrf_fail_json();
    }

    $serviceId = (isset($_REQUEST['sid']) ? $_REQUEST['sid'] : 0);

    $hasAccess = rspanel_hasUserAccess($serviceId);

    if(!$hasAccess){
       $action = 'noaccess';
    }
    else{
        $order = Capsule::table("mod_reliablesite_orders AS a")
            ->select('a.rsServerId')
            ->leftJoin('tblhosting AS b', 'a.hostingId','=', 'b.id')
            ->where('a.hostingId', $serviceId)
            ->first();

        if($order){
           $vars['sid'] = $serviceId;
           $vars['rsid'] = $order->rsServerId;
        }
    }



    // AJAX tab fragment — render only the requested tab's template, no chrome.
    if($action === 'tab'){
        $tabMap = array(
            'overview'  => 'overview',
            'os'        => 'manageos',
            'kvm'       => 'managekvm',
            'bandwidth' => 'bwstats',
            'backup'    => 'backupstorage',
            'rdns'      => 'reversedns',
            'ddos'      => 'ddosprofile',
        );
        $tab = isset($_REQUEST['tab']) ? $_REQUEST['tab'] : 'overview';
        $method = isset($tabMap[$tab]) ? $tabMap[$tab] : 'overview';

        $dispatcher = new ClientDispatcher();
        $page = $dispatcher->dispatch($method, $vars);

        if(is_array($page) && isset($page['templatefile'])){
            echo rspanel_renderTemplate($page['templatefile'], isset($page['vars']) ? $page['vars'] : array());
        }
        exit;
    }

    if($action == 'getserverpassword'){
        rspanel_get_server_password($vars);
    }
    else if($action == 'getkvmpassword'){
        rspanel_get_kvm_password($vars);
    }
    else if($action == 'installos'){
        rspanel_installos($vars);
    }
    else if($action == 'cancelinstallos'){
        rspanel_cancelinstallos($vars);
    }
    else if($action == 'getpartitioningschemes'){
        rspanel_getpartitioningschemes($vars);
    }
    else if($action == 'dopoweron'){
        rspanel_dopoweron($vars);
    }
    else if($action == 'dopoweroff'){
        rspanel_dopoweroff($vars);
    }
    else if($action == 'enablekvm'){
        rspanel_enablekvm($vars);
    }
    else if($action == 'disablekvm'){
        rspanel_disablekvm($vars);
    }
    else if($action == 'setmacaddress'){
        rspanel_setmacaddress($vars);
    }
    else if($action == 'updatebackupstorage'){
        rspanel_updatebackupstorage($vars);
    }
    else if($action == 'getreversedns'){
        rspanel_getreversedns($vars);
    }
    else if($action == 'setreversedns'){
        rspanel_setreversedns($vars);
    }
    else if($action == 'assignddosip'){
        rspanel_assignddosip($vars);
    }
    else if($action == 'removeddosip'){
        rspanel_removeddosip($vars);
    }
    else if($action == 'getblockips'){
        rspanel_getblockips($vars);
    }


    $dispatcher = new ClientDispatcher();
    return $dispatcher->dispatch($action, $vars);
}

function rspanel_hasUserAccess($serviceId){
    $hasAccess = false;
    $currentClientId = 0;

    /*This class available after 8.0*/
    if(class_exists('\WHMCS\Authentication\CurrentUser')){
        $currentUser = new \WHMCS\Authentication\CurrentUser;
        $client = $currentUser->client();
        $currentClientId = $client->id;
    }
    else{
        $currentClientId = isset($_SESSION['uid']) ? $_SESSION['uid'] : 0;
    }



    if($currentClientId && !empty($serviceId)){
        $order = Capsule::table("mod_reliablesite_orders AS a")
            ->select('a.id', 'b.userid')
            ->leftJoin('tblhosting AS b', 'a.hostingId','=', 'b.id')
            ->where('a.hostingId', $serviceId)
            ->first();

        if($order){
            if($order->userid == $currentClientId){
                $hasAccess = true;
            }
            else{
                logActivity("ReliableSite: User# {$currentClientId} have not access of serviceId# {$serviceId}");
            }
        }
        else{
            logActivity("ReliableSite: Unable to get record in order db for serviceId# {$serviceId}");
        }
    }
    else{
        if(!$currentClientId){
            logActivity("ReliableSite: Unable to detect user for serviceId# {$serviceId}");
        }

        if(empty($serviceId)){
            logActivity("ReliableSite: Unable to detect serviceId for userId# {$currentClientId}");
        }

    }

    return $hasAccess;
}

function rspanel_get_server_password($vars){
    $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
    if (empty($rsServerId)) {
        if (!headers_sent()) { http_response_code(400); header('Content-Type: application/json'); }
        echo json_encode(['success' => false, 'errors' => ['Invalid server.']]);
        exit;
    }
    $resp = rs_getAPIObj()->getServerDetails($rsServerId);
    $password = !empty($resp['success']) ? (string) ($resp['data']['server']['password'] ?? '') : '';
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $password !== '',
        'password' => $password,
        'errors' => $password === '' ? ['Password is not available for this server.'] : [],
    ]);
    exit;
}

function rspanel_get_kvm_password($vars){
    $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
    if (empty($rsServerId)) {
        if (!headers_sent()) { http_response_code(400); header('Content-Type: application/json'); }
        echo json_encode(['success' => false, 'errors' => ['Invalid server.']]);
        exit;
    }
    $resp = rs_getAPIObj()->getKVMDetails($rsServerId);
    $password = !empty($resp['success']) ? (string) ($resp['data']['kvM_Password'] ?? '') : '';
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $password !== '',
        'password' => $password,
        'errors' => $password === '' ? ['KVM password is not available for this server.'] : [],
    ]);
    exit;
}

function rspanel_installos($vars){
    try{
        $success = 0;
        $errors = [];


        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $serverIP = isset($_POST['serverIP']) ? $_POST['serverIP'] : '';
        $licenseKey = isset($_POST['licenseKey']) ? $_POST['licenseKey'] : '';
        $operatingSystemId = isset($_POST['operatingSystemId']) ? $_POST['operatingSystemId'] : '';
        $partitioningSchemeId = isset($_POST['partitioningSchemeId']) ? $_POST['partitioningSchemeId'] : '';

        if(empty($rsServerId)){
            $errors[] = "Server Id is required";
        }

        if(empty($serverIP)){
            $errors[] = "Server IP is required";
        }

        if(empty($operatingSystemId)){
            $errors[] = "Operating System is required";
        }

        if(empty($partitioningSchemeId)){
            $errors[] = "Partitioning Scheme is required";
        }

        if(empty($errors)){

            //unassign call
            $rsAPIObj = rs_getAPIObj();
            $OSInstallResp = $rsAPIObj->OSInstallStart($rsServerId, $serverIP, $operatingSystemId, $partitioningSchemeId, $licenseKey);

            if($OSInstallResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $OSInstallResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Install OS {$e->getMessage()} ");
    }
}

function rspanel_cancelinstallos($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;

        if(!empty($rsServerId)){

            //unassign call
            $rsAPIObj = rs_getAPIObj();
            $OSInstallCancelResp = $rsAPIObj->OSInstallCancel($rsServerId->rsServerId);

            if($OSInstallCancelResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $OSInstallCancelResp['errors'];
            }


        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in OS Install Cancel {$e->getMessage()} ");
    }
}

function rspanel_getpartitioningschemes($vars){
    try{
        $success = 0;
        $errors = [];
        $partitionSchemes = [];

        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $operatingSystemId = isset($_POST['operatingSystemId']) ? $_POST['operatingSystemId'] : '';

        if(empty($rsServerId)){
            $errors[] = "Server Id is required";
        }

        if(empty($operatingSystemId)){
            $errors[] = "Operating System is required";
        }

        if(empty($errors)){

            $rsAPIObj = rs_getAPIObj();
            $partitioningSchemeResp = $rsAPIObj->GetPartitioningSchemes($rsServerId, $operatingSystemId);

            if($partitioningSchemeResp['success'] == true){
                $success = true;
                $partitionSchemes = $partitioningSchemeResp['data'];
            }
            else{
                $errors = $partitioningSchemeResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'partitionSchemes' => $partitionSchemes, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in get Partitioning Scheme {$e->getMessage()} ");
    }
}

function rspanel_dopoweron($vars){
    try{
        $success = 0;
        $errors = [];

        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;

        if(!empty($rsServerId)){

            $rsAPIObj = rs_getAPIObj();
            $powerOnResp = $rsAPIObj->ServerPoweOn($rsServerId);

            if($powerOnResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $powerOnResp['errors'];
            }


        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Server Power On {$e->getMessage()} ");
    }
}

function rspanel_dopoweroff($vars){
    try{
        $success = 0;
        $errors = [];

        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;

        if(!empty($rsServerId)){
            $rsAPIObj = rs_getAPIObj();
            $powerOffResp = $rsAPIObj->ServerPoweOff($rsServerId);

            if($powerOffResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $powerOffResp['errors'];
            }
        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Server Power Off {$e->getMessage()} ");
    }
}

function rspanel_enablekvm($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $remoteIP = isset($_POST['remoteIP']) ? $_POST['remoteIP'] : '';

        if(!empty($rsServerId)){

            $rsAPIObj = rs_getAPIObj();
            $enableKVMResp = $rsAPIObj->ServerEnableKVM($rsServerId, $remoteIP);

            if($enableKVMResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $enableKVMResp['errors'];
            }
        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Enable KVM {$e->getMessage()} ");
    }
}

function rspanel_disablekvm($vars){
    try{
        $success = 0;
        $errors = [];

        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;

        if(!empty($rsServerId)){

            $rsAPIObj = rs_getAPIObj();
            $disableKVMResp = $rsAPIObj->ServerDisableKVM($rsServerId);

            if($disableKVMResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $disableKVMResp['errors'];
            }


        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Disable KVM {$e->getMessage()} ");
    }
}

function rspanel_setmacaddress($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $ip = isset($_POST['ip']) ? $_POST['ip'] : '';
        $macAddrType = isset($_POST['macAddrType']) ? $_POST['macAddrType'] : '';
        $customMAC = isset($_POST['customMAC']) ? $_POST['customMAC'] : '';

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('id','rsServerId')
            ->where('hostingId', $hostingId)
            ->first();

        if(!empty($rsServerId)){

            $isCustomMacEnable = 'false';
            if($macAddrType == 'custom'){
                $isCustomMacEnable = 'true';
            }

            $rsAPIObj = rs_getAPIObj();
            $setMacAddressResp = $rsAPIObj->SetMacAddess($rsServerId, $ip, $isCustomMacEnable, $customMAC);

            if($setMacAddressResp['success'] == true){
                $success = true;
            }
            else{
                $errors = $setMacAddressResp['errors'];
            }


        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Set Mac Address {$e->getMessage()} ");
    }
}

function rspanel_updatebackupstorage($vars){

    try{
        $success = 0;
        $errors = [];

        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;

        $ftpPasswords = isset($_POST['ftpPassword']) ? $_POST['ftpPassword'] : '';
        $enable = isset($_POST['enable']) ? $_POST['enable'] : '';
        $ftpAccountIds = isset($_POST['ftpAccountId']) ? $_POST['ftpAccountId'] : '';

        if(!empty($rsServerId)){



                if(is_array($ftpAccountIds)){

                    foreach($ftpAccountIds as $index => $ftpAccountId){

                        $isEnable = $enable[$index];
                        $ftpPassword = $ftpPasswords[$index];

                        if(!empty($ftpPassword)){

                            $rsAPIObj = rs_getAPIObj();
                            $setFTPAccountResp = $rsAPIObj->SetFTPAccount($ftpAccountId, $isEnable, $ftpPassword);

                            if($setFTPAccountResp['success'] == true){
                                $success = true;
                            }
                            else{
                                $success = false;
                                $errors = $setFTPAccountResp['errors'];
                                break;
                            }
                        }
                        else{
                            $success = false;
                            $errors[] = "Password is required";
                            break;
                        }
                    }
                }
                else{
                    $errors[] = "Missing Data";
                }

        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Set Mac Address {$e->getMessage()} ");
    }
}

function rspanel_getreversedns($vars){
    try{
        $success = 0;
        $errors = [];
        $dnsRecord = '';
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $ipAddressId = isset($_POST['ipAddressId']) ? $_POST['ipAddressId'] : '';
        $ipAddress = isset($_POST['ipAddress']) ? $_POST['ipAddress'] : '';


        $order = Capsule::table("mod_reliablesite_orders")
            ->select('id','rsServerId')
            ->where('hostingId', $hostingId)
            ->first();

        if(!empty($rsServerId)){


            $rsAPIObj = rs_getAPIObj();

            $getServerResp = $rsAPIObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){

                $ipAddressList = $getServerResp['data']['ipAddressList'];

                //check has access of this ipaddress
                $hasIPAccess = false;
                foreach($ipAddressList as $ipData){
                    if($ipAddressId == $ipData['ipAddressId']){
                        $hasIPAccess = true;
                        break;
                    }
                }

                if($hasIPAccess === true){
                    //get rDNS Record
                    $dnsRecordResp = $rsAPIObj->getReverseDNSRecord($ipAddressId, $ipAddress);

                    if($dnsRecordResp['success'] == true){
                        $success = 1;
                        $dnsRecord = $dnsRecordResp['data'];
                    }
                    else{
                        $errors = $dnsRecordResp['errors'];
                    }
                }
                else{
                    $errors[] = "No Access";
                }
            }
            else{
                $errors = $getServerResp['errors'];
            }

        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors, 'dnsRecord' => $dnsRecord));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Get Reverse DNS {$e->getMessage()} ");
    }
}

function rspanel_setreversedns($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? $vars['rsid'] : 0;
        $ipAddressId = isset($_POST['ipAddressId']) ? $_POST['ipAddressId'] : '';
        $ipAddress = isset($_POST['ipAddress']) ? $_POST['ipAddress'] : '';
        $rDNSRecord = isset($_POST['rDNSRecord']) ? $_POST['rDNSRecord'] : '';


        if(!empty($rsServerId)){


                $rsAPIObj = rs_getAPIObj();

                $getServerResp = $rsAPIObj->getServerDetails($rsServerId);

                if($getServerResp['success'] == true){

                    $ipAddressList = $getServerResp['data']['ipAddressList'];

                    //check has access of this ipaddress
                    $hasIPAccess = false;
                    foreach($ipAddressList as $ipData){
                        if($ipAddressId == $ipData['ipAddressId']){
                            $hasIPAccess = true;
                            break;
                        }
                    }

                    if($hasIPAccess === true){
                        //Set rDNS Record
                        $dnsRecordResp = $rsAPIObj->setReverseDNSRecord($ipAddressId, $ipAddress, $rDNSRecord);

                        if($dnsRecordResp['success'] == true){
                            $success = 1;
                        }
                        else{
                            $errors = $dnsRecordResp['errors'];
                        }
                    }
                    else{
                        $errors[] = "No Access";
                    }
                }
                else{
                    $errors = $getServerResp['errors'];
                }


        }
        else{
            $errors[] = "Invalid Server Id";
        }


        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Get Reverse DNS {$e->getMessage()} ");
    }
}

function rspanel_getblockips($vars){
    try{
        $success = 0;
        $errors = [];
        $ips = [];
        $rsServerId = isset($vars['rsid']) ? (int)$vars['rsid'] : 0;
        $ipAddressId = isset($_POST['ipAddressId']) ? (int)$_POST['ipAddressId'] : (isset($_GET['ipAddressId']) ? (int)$_GET['ipAddressId'] : 0);

        if($rsServerId <= 0){
            $errors[] = "Invalid Server Id";
        }
        elseif($ipAddressId <= 0){
            $errors[] = "Invalid IP block";
        }
        else{
            $rsAPIObj = rs_getAPIObj();
            $getServerResp = $rsAPIObj->getServerDetails($rsServerId);
            if($getServerResp['success'] == true){
                $ipAddressList = $getServerResp['data']['ipAddressList'];

                $blockOk = false;
                foreach($ipAddressList as $ipData){
                    if((int)$ipData['ipAddressId'] === $ipAddressId){
                        $blockOk = true;
                        break;
                    }
                }

                if($blockOk){
                    // Falls back to local CIDR expansion when the API returns no
                    // IPs for this block (e.g. single-IP /32 blocks).
                    $ips = rs_getBlockIps($rsAPIObj, $ipAddressId, $ipAddressList);
                    if(!empty($ips)){
                        $success = 1;
                    }
                    else{
                        $errors[] = "No IP addresses are available for this IP block.";
                    }
                }
                else{
                    $errors[] = "The requested IP block is not assigned to this server";
                }
            }
            else{
                $errors = $getServerResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors, 'ips' => $ips));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Get Block IPs {$e->getMessage()} ");
    }
}

function rspanel_assignddosip($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? (int)$vars['rsid'] : 0;
        $profile = isset($_POST['profile']) ? $_POST['profile'] : '';
        $ipInput = isset($_POST['ipInput']) ? trim($_POST['ipInput']) : '';

        $dataSourceId = 0;
        $profileId = 0;
        if(strpos($profile, ':') !== false){
            list($dataSourceId, $profileId) = explode(':', $profile, 2);
            $dataSourceId = (int)$dataSourceId;
            $profileId = (int)$profileId;
        }

        if($rsServerId <= 0){
            $errors[] = "Invalid Server Id";
        }
        elseif($dataSourceId <= 0 || $profileId <= 0){
            $errors[] = "Invalid profile selection";
        }
        elseif($ipInput === ''){
            $errors[] = "Please select an IP";
        }
        else{
            $rsAPIObj = rs_getAPIObj();
            $getServerResp = $rsAPIObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){
                $ipAddressList = $getServerResp['data']['ipAddressList'];

                if(rs_ipBelongsToServer($ipInput, $ipAddressList)){
                    $resp = $rsAPIObj->assignDDoSProfileIp($dataSourceId, $profileId, $ipInput);
                    if($resp['success'] == true){
                        $success = 1;
                    }
                    else{
                        $errors = $resp['errors'];
                    }
                }
                else{
                    $errors[] = "The requested IP is not assigned to this server";
                }
            }
            else{
                $errors = $getServerResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Assign DDoS IP {$e->getMessage()} ");
    }
}

function rspanel_removeddosip($vars){
    try{
        $success = 0;
        $errors = [];
        $rsServerId = isset($vars['rsid']) ? (int)$vars['rsid'] : 0;
        $dataSourceId = isset($_POST['dataSourceId']) ? (int)$_POST['dataSourceId'] : 0;
        $profileId = isset($_POST['profileId']) ? (int)$_POST['profileId'] : 0;
        $ipId = isset($_POST['ipId']) ? (int)$_POST['ipId'] : 0;
        $ipAddress = isset($_POST['ipAddress']) ? trim($_POST['ipAddress']) : '';

        if($rsServerId <= 0){
            $errors[] = "Invalid Server Id";
        }
        elseif($dataSourceId <= 0 || $profileId <= 0 || $ipId <= 0){
            $errors[] = "Invalid request";
        }
        else{
            $rsAPIObj = rs_getAPIObj();
            $getServerResp = $rsAPIObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){
                $ipAddressList = $getServerResp['data']['ipAddressList'];

                if(rs_ipBelongsToServer($ipAddress, $ipAddressList)){
                    $resp = $rsAPIObj->removeDDoSProfileIp($dataSourceId, $profileId, $ipId);
                    if($resp['success'] == true){
                        $success = 1;
                    }
                    else{
                        $errors = $resp['errors'];
                    }
                }
                else{
                    $errors[] = "The requested IP is not assigned to this server";
                }
            }
            else{
                $errors = $getServerResp['errors'];
            }
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Remove DDoS IP {$e->getMessage()} ");
    }
}

function rspanel_saveimportproductsetting($vars){
    try{
        $success = 0;
        $errors = [];

        $importPackageGroup = isset($_POST['import_package_group']) ? $_POST['import_package_group'] : 0;
        $importProfitMargin = isset($_POST['import_profit_margin']) ? trim($_POST['import_profit_margin']) : 0;
        $importMarginType = isset($_POST['import_margin_type']) && $_POST['import_margin_type'] === 'fixed' ? 'fixed' : 'percentage';
        $importConfigMarginMode = (isset($_POST['import_config_margin_mode']) && $_POST['import_config_margin_mode'] === 'custom') ? 'custom' : 'inherit';
        $importConfigProfitMargin = isset($_POST['import_config_profit_margin']) ? trim($_POST['import_config_profit_margin']) : '';
        $importConfigMarginType = isset($_POST['import_config_margin_type']) && $_POST['import_config_margin_type'] === 'fixed' ? 'fixed' : 'percentage';
        $importCurrencyCode = isset($_POST['import_currency_code']) ? $_POST['import_currency_code'] : [];
        $importConfigStyle = isset($_POST['import_config_style']) ? $_POST['import_config_style'] : '';
        $importEnableCronEmail = isset($_POST['import_enable_cron_email']) ? $_POST['import_enable_cron_email'] : 'no';
        $importSyncAdminId = isset($_POST['import_sync_admin_id']) ? (int) $_POST['import_sync_admin_id'] : 0;
        $importExcludedProducts = isset($_POST['import_excluded_products']) ? $_POST['import_excluded_products'] : [];
        $skipPriceSyncProducts = isset($_POST['skip_price_sync']) ? $_POST['skip_price_sync'] : [];
        $syncCronFrequency = isset($_POST['sync_cron_frequency']) ? $_POST['sync_cron_frequency'] : '*/15 * * * *';
        $orderDefaultPaymentMethod = isset($_POST['order_default_payment_method']) ? trim($_POST['order_default_payment_method']) : '';
        $orderHostnameBase = isset($_POST['order_hostname_base']) ? strtolower(trim($_POST['order_hostname_base'])) : '';
        $orderHostnameBase = rtrim($orderHostnameBase, '.');
        if ($orderHostnameBase === '') { $orderHostnameBase = 'dedicados.linknacional.com'; }
        $importSetupFeeDefault = isset($_POST['import_setup_fee_default']) ? trim($_POST['import_setup_fee_default']) : '';
        $setupFeeOverrides = isset($_POST['setup_fee_override']) && is_array($_POST['setup_fee_override']) ? $_POST['setup_fee_override'] : [];

        if(empty($importPackageGroup)){
            $errors[] = "Please Select Product Group";
        }

        if($importProfitMargin === '' || !is_numeric($importProfitMargin)){
            $errors[] = "Please Enter Valid Price Adjustment";
        }

        if($importConfigMarginMode === 'custom' && ($importConfigProfitMargin === '' || !is_numeric($importConfigProfitMargin))){
            $errors[] = "Please Enter Valid Config Option Price Adjustment";
        }

        if(empty($importCurrencyCode)){
            $errors[] = "Please Select Currency";
        }

        if(empty($importConfigStyle)){
            $errors[] = "Please Select Config Option Style";
        }

        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $orderHostnameBase) || strlen($orderHostnameBase) > 240) {
            $errors[] = "Please enter a valid hostname base (lowercase FQDN, no underscores).";
        }

        if ($importSyncAdminId > 0 && !Capsule::table('tbladmins')->where('id', $importSyncAdminId)->where('disabled', 0)->exists()) {
            $errors[] = "Please select a valid Sync Report Recipient";
        }

        if ($importSetupFeeDefault !== '' && !is_numeric($importSetupFeeDefault)) {
            $errors[] = "Please enter a valid Default Setup Fee";
        }

        $normalizedSetupFeeOverrides = [];
        if (!empty($setupFeeOverrides)) {
            foreach ($setupFeeOverrides as $productId => $value) {
                $value = trim((string) $value);
                if ($value === '') {
                    continue;
                }
                if (!is_numeric($value) || (float) $value < 0) {
                    $errors[] = "Please enter a valid setup fee override for product #{$productId}";
                    break;
                }
                $normalizedSetupFeeOverrides[(int) $productId] = number_format((float) $value, 2, '.', '');
            }
        }

        if(empty($errors)){

            $importCurrencyCode = implode(',', $importCurrencyCode);
            $importExcludedProducts = implode(',', $importExcludedProducts);

            rsSaveSettings('import_package_group', $importPackageGroup);
            rsSaveSettings('import_profit_margin', $importProfitMargin);
            rsSaveSettings('import_margin_type', $importMarginType);
            rsSaveSettings('import_config_margin_mode', $importConfigMarginMode);
            rsSaveSettings('import_config_profit_margin', $importConfigProfitMargin);
            rsSaveSettings('import_config_margin_type', $importConfigMarginType);
            rsSaveSettings('import_currency_code', $importCurrencyCode);
            rsSaveSettings('import_config_style', $importConfigStyle);
            rsSaveSettings('import_enable_cron_email', $importEnableCronEmail);
            rsSaveSettings('import_sync_admin_id', $importSyncAdminId);
            rsSaveSettings('sync_cron_frequency', $syncCronFrequency);
            rsSaveSettings('import_excluded_products', $importExcludedProducts);
            rsSaveSettings('import_setup_fee_default', $importSetupFeeDefault);
            rsSaveSettings('import_setup_fee_overrides', json_encode($normalizedSetupFeeOverrides));
            rsSaveSettings('order_default_payment_method', $orderDefaultPaymentMethod);
            rsSaveSettings('order_hostname_base', $orderHostnameBase);

            $skipPriceSyncIds = array_values(array_filter(array_map('intval', (array)$skipPriceSyncProducts)));
            Capsule::table('mod_reliablesite_sync')->update(['skip_price_sync' => 0]);
            if (!empty($skipPriceSyncIds)) {
                Capsule::table('mod_reliablesite_sync')
                    ->whereIn('inventory_id', $skipPriceSyncIds)
                    ->update(['skip_price_sync' => 1]);
            }

            $success = 1;
        }

        header('Content-Type: application/json');
        echo json_encode(array('success' => $success, 'errors' => $errors));
        exit();
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Save Import setting {$e->getMessage()}");
    }

}

/**
 * Create an order at ReliableSite via the Order API for a pending WHMCS service.
 * Triggered manually from the Pending Orders tab. Records the submission so the
 * service is not re-submitted, and treats an idempotency replay as success.
 */
function rspanel_create_order(){
    $success = 0;
    $errors = [];

    try{
        $hostingId = isset($_POST['hostingId']) ? (int) $_POST['hostingId'] : 0;
        $paymentMethod = isset($_POST['paymentMethod']) ? trim($_POST['paymentMethod']) : '';
        $promoCode = isset($_POST['promoCode']) ? trim($_POST['promoCode']) : '';
        $configurationId = isset($_POST['configurationId']) ? (int) $_POST['configurationId'] : 0;

        if(!$hostingId){
            $errors[] = "Please select a service";
        }

        $hosting = null;
        if(empty($errors)){
            $hosting = Capsule::table('tblhosting AS h')
                ->leftJoin('tblproducts AS p', 'p.id', '=', 'h.packageid')
                ->where('h.id', $hostingId)
                ->first(['h.id', 'h.packageid', 'h.billingcycle', 'h.domain', 'h.domainstatus', 'p.servertype']);

            if(!$hosting || $hosting->servertype !== 'autorelease'){
                $errors[] = "Invalid service.";
            }
            else if($hosting->domainstatus !== 'Pending'){
                $errors[] = "Only services in Pending status can be submitted to the Order API.";
            }
        }

        if(empty($errors)){
            $assigned = Capsule::table('mod_reliablesite_orders')->where('hostingId', $hostingId)->first();
            if($assigned){
                $errors[] = "A server is already assigned to this service.";
            }

            $submitted = Capsule::table('mod_reliablesite_order_submissions')
                ->where('hostingId', $hostingId)
                ->where('status', 'submitted')
                ->first();
            if($submitted){
                $errors[] = "An order has already been submitted for this service (RS Order #" . (int) $submitted->rsOrderId . ").";
            }
        }

        $request = null;
        if(empty($errors)){
            // If the admin picked a reseller configuration in the modal, learn it.
            if($configurationId > 0){
                rs_setProductConfigurationId($hosting->packageid, $configurationId);
            }

            // Auto-resolve the reseller promo when the admin didn't supply one.
            if($promoCode === ''){
                $invId = Capsule::table('mod_reliablesite_sync')
                    ->where('product_id', $hosting->packageid)
                    ->value('inventory_id');
                if(!empty($invId)){
                    $promo = rs_resolveResellerPromo($hosting->packageid, (int) $invId);
                    if(!empty($promo['promoCode']) && empty($promo['needsSelection'])){
                        $promoCode = $promo['promoCode'];
                    }
                }
            }

            list($request, $mapErrors) = rs_buildCreateOrderRequest($hosting, $paymentMethod, $promoCode);
            if(!empty($mapErrors)){
                $errors = $mapErrors;
            }
        }

        if(empty($errors)){
            // Generate-or-reuse the idempotency key. The pending row is written
            // BEFORE the POST so a retry after a timeout reuses the same key and
            // the server replays the original order rather than creating a duplicate.
            $existingRow = Capsule::table('mod_reliablesite_order_submissions')
                ->where('hostingId', $hostingId)
                ->whereIn('status', ['pending', 'failed'])
                ->orderBy('id', 'desc')
                ->first();

            if($existingRow){
                $idempotencyKey = $existingRow->idempotencyKey;
                Capsule::table('mod_reliablesite_order_submissions')
                    ->where('id', $existingRow->id)
                    ->update([
                        'status' => 'pending',
                        'paymentMethod' => $request['paymentMethod'],
                        'billingCycle' => $request['billingCycle'],
                        'promoCode' => ($promoCode !== '' ? $promoCode : null),
                        'rsProductId' => $request['productId'],
                        'lastError' => null,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            }
            else{
                $idempotencyKey = 'rspanel-' . $hostingId . '-' . bin2hex(random_bytes(8));
                Capsule::connection()->table('mod_reliablesite_order_submissions')->insert([
                    'hostingId' => $hostingId,
                    'idempotencyKey' => $idempotencyKey,
                    'paymentMethod' => $request['paymentMethod'],
                    'billingCycle' => $request['billingCycle'],
                    'promoCode' => ($promoCode !== '' ? $promoCode : null),
                    'rsProductId' => $request['productId'],
                    'status' => 'pending',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $api = rs_getOrderAPIObj();
            $setupErrors = $api->getErrors();
            if(!empty($setupErrors)){
                Capsule::table('mod_reliablesite_order_submissions')
                    ->where('idempotencyKey', $idempotencyKey)
                    ->update(['status' => 'failed', 'lastError' => implode('; ', $setupErrors), 'updated_at' => date('Y-m-d H:i:s')]);
                $errors = $setupErrors;
            }
            else{
                $resp = $api->createOrder($request, $idempotencyKey);
                $httpCode = isset($resp['httpCode']) ? (int) $resp['httpCode'] : 0;
                $data = (isset($resp['data']) && is_array($resp['data'])) ? $resp['data'] : [];

                // 201 (fresh or replayed) is success. 409 = same key, different body
                // (a genuine conflict) — surfaced as an error for the admin to review.
                if($httpCode === 201 || ($httpCode === 200 && isset($data['orderId']))){
                    Capsule::table('mod_reliablesite_order_submissions')
                        ->where('idempotencyKey', $idempotencyKey)
                        ->update([
                            'rsOrderId' => isset($data['orderId']) ? (int) $data['orderId'] : null,
                            'rsInvoiceId' => isset($data['invoiceId']) ? (int) $data['invoiceId'] : null,
                            'rsProductIds' => isset($data['productIds']) ? $data['productIds'] : null,
                            'rsProductId' => isset($data['productId']) ? (int) $data['productId'] : $request['productId'],
                            'replayed' => !empty($data['replayed']) ? 1 : 0,
                            'status' => 'submitted',
                            'lastError' => null,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    $success = 1;
                }
                else{
                    $failMsg = !empty($resp['errors']) ? implode('; ', $resp['errors']) : 'Order creation failed.';
                    Capsule::table('mod_reliablesite_order_submissions')
                        ->where('idempotencyKey', $idempotencyKey)
                        ->update(['status' => 'failed', 'lastError' => $failMsg, 'updated_at' => date('Y-m-d H:i:s')]);
                    $errors = !empty($resp['errors']) ? $resp['errors'] : ['Order creation failed.'];
                }
            }
        }
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Create Order {$e->getMessage()}");
        $errors[] = "An unexpected error occurred while creating the order.";
    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors));
    exit();
}

/**
 * Return the Order API payment methods (optionally filtered by product) as JSON
 * for the Create Order modal's gateway dropdown.
 */
function rspanel_get_payment_methods(){
    $success = 0;
    $errors = [];
    $paymentMethods = [];

    try{
        $productId = isset($_REQUEST['productId']) ? (int) $_REQUEST['productId'] : 0;

        $api = rs_getOrderAPIObj();
        $setupErrors = $api->getErrors();
        if(!empty($setupErrors)){
            $errors = $setupErrors;
        }
        else{
            $resp = $api->getPaymentMethods($productId ?: null);
            if(!empty($resp['success']) && isset($resp['data']['paymentMethods']) && is_array($resp['data']['paymentMethods'])){
                foreach($resp['data']['paymentMethods'] as $pm){
                    $module = isset($pm['module']) ? $pm['module'] : '';
                    $paymentMethods[] = [
                        'module' => $module,
                        'displayName' => isset($pm['displayName']) && $pm['displayName'] !== '' ? $pm['displayName'] : $module,
                    ];
                }
                $success = 1;
            }
            else{
                $errors = !empty($resp['errors']) ? $resp['errors'] : ['Could not load payment methods.'];
            }
        }
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Get Payment Methods {$e->getMessage()}");
        $errors[] = "An unexpected error occurred while loading payment methods.";
    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors, 'paymentMethods' => $paymentMethods));
    exit();
}

/**
 * Return reseller promo codes (full list + best-effort auto-resolution for the
 * service's product) as JSON for the Create Order modal.
 */
function rspanel_get_reseller_promos(){
    $success = 0;
    $errors = [];
    $promoCodes = [];
    $resolved = null;

    try{
        $hostingId = isset($_REQUEST['hostingId']) ? (int) $_REQUEST['hostingId'] : 0;
        $packageId = 0;
        $inventoryId = 0;

        if($hostingId){
            $packageId = (int) Capsule::table('tblhosting')->where('id', $hostingId)->value('packageid');
        }
        if($packageId){
            $inventoryId = (int) Capsule::table('mod_reliablesite_sync')->where('product_id', $packageId)->value('inventory_id');
        }

        $api = rs_getOrderAPIObj();
        $setupErrors = $api->getErrors();
        if(!empty($setupErrors)){
            $errors = $setupErrors;
        }
        else{
            $resp = $api->getResellerPromoCodes();
            if(isset($resp['httpCode']) && (int) $resp['httpCode'] === 403){
                $errors[] = "Reseller promo codes are not available for this account.";
            }
            else{
                $promoCodes = rs_resellerPromoRows($resp);
                $success = 1;
            }

            if($packageId && $inventoryId){
                $resolved = rs_resolveResellerPromo($packageId, $inventoryId);
            }
        }
    }
    catch (Exception $e){
        logActivity("ReliableSite: Error in Get Reseller Promos {$e->getMessage()}");
        $errors[] = "An unexpected error occurred while loading reseller promo codes.";
    }

    header('Content-Type: application/json');
    echo json_encode(array('success' => $success, 'errors' => $errors, 'promoCodes' => $promoCodes, 'resolved' => $resolved));
    exit();
}
