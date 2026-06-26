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
        'version' => '6.1',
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
            });
        }
        elseif (!Capsule::schema()->hasColumn('mod_reliablesite_sync', 'skip_price_sync')) {
            Capsule::schema()->table('mod_reliablesite_sync', function ($table) {
                $table->boolean('skip_price_sync')->default(false);
            });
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
    else{
        $dispatcher = new AdminDispatcher();
        $response = $dispatcher->dispatch($action, $vars);
        echo $response;
    }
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

                $client = Capsule::table("mod_reliablesite_customers")
                        ->select('rsUserId','rsUserName')
                        ->where('clientId', $clientId)
                        ->first();

                if($client){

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
                    $errors[] = "Customer does not exist. Please create it first";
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

    if($action == 'installos'){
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

        $operatingSystemId = isset($_POST['operatingSystemId']) ? $_POST['operatingSystemId'] : '';


        if(empty($operatingSystemId)){
            $errors[] = "Operating System is required";
        }

        if(empty($errors)){

            $rsAPIObj = rs_getAPIObj();
            $partitioningSchemeResp = $rsAPIObj->GetPartitioningSchemes($operatingSystemId);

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
                    $resp = $rsAPIObj->getReverseDNSIPs($ipAddressId);
                    if($resp['success'] == true){
                        $success = 1;
                        $ips = $resp['data'];
                    }
                    else{
                        $errors = $resp['errors'];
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

        if ($importSyncAdminId > 0 && !Capsule::table('tbladmins')->where('id', $importSyncAdminId)->where('disabled', 0)->exists()) {
            $errors[] = "Please select a valid Sync Report Recipient";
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
