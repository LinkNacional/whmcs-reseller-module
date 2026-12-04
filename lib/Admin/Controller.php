<?php

namespace WHMCS\Module\Addon\rspanel\Admin;

require_once __DIR__ . '/SetupStatus.php';
require_once __DIR__ . '/VersionFeed.php';

use WHMCS\Database\Capsule;
/**
 * Admin Area Controller
 */
class Controller{

    public function index($vars)
    {
        $modulelink = $vars['modulelink'];
        // Local checks only: dashboard rendering must not refresh tokens or call the inventory API.
        $key = Capsule::table('tbladdonmodules')->where('module', 'rspanel')->where('setting', 'apiKey')->value('value');
        $groupId = (int) rsGetSettings('import_package_group');
        $groupExists = $groupId > 0 && Capsule::table('tblproductgroups')->where('id', $groupId)->exists();
        $currencyIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) rsGetSettings('import_currency_code'))))));
        $validRateCount = $currencyIds ? Capsule::table('tblcurrencies')->whereIn('id', $currencyIds)->where('rate', '>', 0)->count() : 0;
        $currenciesValid = SetupStatus::currenciesReady(
            count($currencyIds),
            $validRateCount,
            Capsule::table('tblcurrencies')->where('code', 'USD')->where('rate', '>', 0)->exists()
        );
        $status = SetupStatus::assess([
            'api_key' => trim((string) $key) !== '',
            'group_exists' => $groupExists,
            'margin' => rsGetSettings('import_profit_margin'),
            'currencies_valid' => $currenciesValid,
            'style' => rsGetSettings('import_config_style'),
            'product_count' => Capsule::table('mod_reliablesite_sync')->join('tblproducts', 'tblproducts.id', '=', 'mod_reliablesite_sync.product_id')->count(),
        ]);
        // Per-product last_sync is only set on creation; logs record each completed run.
        $recentLogs = Capsule::table('mod_reliablesite_sync_logs')->orderBy('date', 'desc')->limit(5)->get(['date', 'log']);
        $latestLog = $recentLogs->first();
        $sync = SetupStatus::syncResult($latestLog ? $latestLog->date : 0, $latestLog ? $latestLog->log : '');
        $runs = [];
        foreach ($recentLogs as $run) {
            $runs[] = ['date' => (int) $run->date, 'log' => $run->log];
        }
        // Cron uses the host's wall-clock timezone, which can differ from WHMCS/PHP's UTC setting.
        $hostTimezone = @file_get_contents('/etc/timezone');
        $recurringSync = SetupStatus::cronEvidence($runs, rsGetSettings('sync_cron_frequency') ?: '*/15 * * * *', time(), trim((string) $hostTimezone) ?: null);
        $installedVersion = rspanel_config()['version'];
        $publishedVersion = VersionFeed::fetch();
        $base = htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8');
        $catalog = $base . '&amp;action=products';
        $html = rs_adminNavTabs($modulelink, 'index');
        $html .= '<div class="rs-setup"><h2>Get ready to sell</h2><p>Follow these steps to publish and maintain your ReliableSite catalog.</p><ol class="rs-setup-steps">';
        $steps = [
            ['API key', $status['api'], 'Add your API key in WHMCS Addon Modules settings.', 'configaddonmods.php'],
            ['Product group', $status['group'], 'Choose where imported servers appear.', $catalog . '#import_package_group'],
            ['Pricing and currencies', $status['pricing'] && $status['currencies'] && $status['style'], 'Set a margin, select currencies, ensure USD has an exchange rate in WHMCS, and choose an option style.', $catalog . '#import_profit_margin'],
            ['Import products', $status['imported'], 'Save catalog settings, review exclusions, then run the first sync.', $base . '&amp;action=syncmanually'],
        ];
        foreach ($steps as $step) {
            $html .= '<li>' . SetupStatus::statusMark($step[1]) . '<span class="rs-setup-state">' . ($step[1] ? 'Ready' : 'Needs attention') . '</span><strong>' . htmlspecialchars($step[0], ENT_QUOTES, 'UTF-8') . '</strong><p>' . htmlspecialchars($step[2], ENT_QUOTES, 'UTF-8') . '</p><a href="' . $step[3] . '">' . ($step[1] ? 'Review' : 'Continue') . ' &rarr;</a></li>';
        }
        $html .= '</ol><div class="rs-overview-panels"><section class="rs-overview-card"><h3><i class="fa fa-heartbeat" aria-hidden="true"></i> Catalog health</h3>' . SetupStatus::cronIndicator($recurringSync);
        $html .= '<p><strong>' . (int) $status['product_count'] . '</strong> imported products</p>';
        if ($sync['state'] === 'completed') {
            $html .= '<p><strong>Latest sync completed</strong> ' . htmlspecialchars(date('Y-m-d H:i T', $sync['date']), ENT_QUOTES, 'UTF-8') . '</p>';
        } elseif ($sync['state'] === 'failed') {
            $html .= '<p><strong>Latest sync needs attention</strong> (' . htmlspecialchars(date('Y-m-d H:i T', $sync['date']), ENT_QUOTES, 'UTF-8') . '). <a href="' . $base . '&amp;action=viewlogs">View logs</a>.</p>';
        } else {
            $html .= '<p><strong>No sync recorded yet.</strong> Run the first import to populate the catalog.</p>';
        }
        $html .= '<a href="' . $catalog . '#sync_cron_frequency">View sync setup &rarr;</a></section>';
        $html .= '<section class="rs-overview-card"><h3><i class="fa fa-arrow-circle-up" aria-hidden="true"></i> Module upgrades</h3>' . VersionFeed::render($installedVersion, $publishedVersion) . '</section></div></div>';
        $html .= VersionFeed::renderModal($publishedVersion);
        $html .= '<style>.rs-setup{max-width:1100px}.rs-setup-steps,.rs-overview-panels{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;padding:0}.rs-setup-steps{list-style:none}.rs-setup-steps li,.rs-overview-card{border:1px solid #ddd;border-radius:5px;padding:18px;background:#fff;min-width:0}.rs-setup-steps li,.rs-overview-card{position:relative}.rs-setup-check,.rs-health-check,.rs-health-pending{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:#258247;color:#fff;font-size:13px}.rs-setup-check{position:absolute;top:16px;right:16px}.rs-health-pending{background:#777}.rs-health-indicator{position:absolute;top:13px;right:16px;display:flex;align-items:center;gap:8px}.rs-overview-card h3{padding-right:75px}.rs-health-help{position:relative}.rs-health-help summary{display:flex;align-items:center;justify-content:center;width:32px;height:32px;cursor:pointer;color:#355d72;font-size:17px;list-style:none}.rs-health-help summary::-webkit-details-marker{display:none}.rs-health-help summary:focus{outline:2px solid #2576a8;outline-offset:1px}.rs-health-tooltip{display:none;position:absolute;right:0;top:36px;width:280px;max-width:calc(100vw - 70px);padding:12px;background:#fff;color:#333;border:1px solid #aaa;border-radius:4px;box-shadow:0 4px 14px rgba(0,0,0,.18);font-size:13px;line-height:1.45;z-index:20}.rs-health-help[open] .rs-health-tooltip,.rs-health-help:hover .rs-health-tooltip,.rs-health-help:focus-within .rs-health-tooltip{display:block}.rs-setup-steps li p{min-height:55px}.rs-setup-state{display:block;font-size:12px;text-transform:uppercase;font-weight:bold;color:#355d72;margin-bottom:8px;padding-right:30px}.rs-overview-panels{grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));margin-top:16px}.rs-overview-card h3{font-size:17px;margin:0 0 18px;color:#333}.rs-overview-card p{margin:0 0 12px}.rs-overview-card .rs-card-note{color:#555}.rs-overview-card a{display:inline-block;margin-top:4px}.rs-version-changes{padding-left:20px;overflow-wrap:anywhere}.rs-version-changes li{margin-bottom:7px}.rs-version-current{color:#267d43;font-weight:bold}.rs-version-current .fa,.rs-version-notice .fa{margin-right:6px}.rs-version-notice{color:#245f8a;font-weight:bold}.rs-changelog-modal .modal-body{max-height:65vh;overflow-y:auto}</style>';
        return $html;
    }

    public function customers($vars)
    {

        try{
            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];
            $customersData = [];
            $customerIds = [];

            $page = isset($_REQUEST['page']) ? $_REQUEST['page'] : 1;
            $search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
            $filterField = isset($_REQUEST['filterField']) ? $_REQUEST['filterField'] : '';

            $pageLink = $modulelink.'&action=customers';
            if(!empty($search) && !empty($filterField)){
                $pageLink .= '&filterField='.$filterField.'&search='.$search;
            }


            $prevPage = $page - 1 ;
            if($page == 1){
                $prevPage = 1;
            }
            $nextPage = $page + 1 ;

            /*get all customer*/
            $apiObj = rs_getAPIObj();
            $getCustomerResp = $apiObj->getCustomers($page, $search, $filterField);

            if($getCustomerResp['success'] != true){
                $errors = $getCustomerResp['errors'];
            }
            else{
                $customers = $getCustomerResp['data'];
                foreach($customers as $customer){
                    $customersData[$customer['userId']] = [
                        'rsUserId' => $customer['userId'],
                        'rsUserName' => $customer['userName'],
                        'rsEmailAddress' => $customer['emailAddress'],
                        'clientId' => '',
                        'clientName' => ''
                    ];

                    $customerIds[] = $customer['userId'];
                }

                $whmcsCustomers = Capsule::table("mod_reliablesite_customers")
                        ->select('rsUserId','tblclients.id', 'tblclients.firstname', 'tblclients.lastname', 'tblclients.email')
                        ->join('tblclients', 'tblclients.id','=', 'mod_reliablesite_customers.clientId')
                        ->whereIn('rsUserId', $customerIds)
                        ->get();

                foreach($whmcsCustomers as $whmcsCustomer){
                    $rsUserId = $whmcsCustomer->rsUserId;
                    if(isset($customersData[$rsUserId])){
                        $customersData[$rsUserId]['clientId'] = $whmcsCustomer->id;
                        $customersData[$rsUserId]['clientName'] = $whmcsCustomer->firstname.' '.$whmcsCustomer->lastname;
                    }
                }

            }

            ?>
            <p>
                <?php echo rs_adminNavTabs($modulelink, 'customers'); ?>
            </p>
            <h2>Add ReliableSite user</h2>
            <form id="rsAddCustomer" method="post" action="<?php echo $modulelink ?>&action=addcustomer">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel">User Name</td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250 input-inline" name="username" value="">
                            </td>
                            <td class="fieldlabel">Email</td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250 input-inline" name="email" value="">
                            </td>
                            <td class="fieldlabel"><?php echo $LANG['password.Label']; ?></td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250 input-inline" name="password" id="inputPassword" autocomplete="off" value="">
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="btn-container">
                    <input type="submit" id="btnAddCusomer" value="Add ReliableSite user" class="btn btn-primary">
                </div>
            </form>
            <script type="text/javascript">
                jQuery(document).ready(function(){
                    jQuery("form#rsAddCustomer").submit(function(e){
                        e.preventDefault();

                        var btn = jQuery("form#rsAddCustomer input#btnAddCusomer");

                        btn.attr('disabled',true);
                        var oldBtnHtml = btn.val();

                        btn.val('Adding...');

                        var url = jQuery(this).attr('action');
                        var data = jQuery(this).serialize();

                        $.ajax({
                            url : url,
                            method : "post",
                            data : data
                        }).done(function (result) {
                            if(result.success == 1){

                                swal({
                                        title: "Success",
                                        text: "Customer added successfully!",
                                        type: "success"
                                    },
                                    function(){
                                        location.reload();
                                    }
                                );

                            }
                            else{
                                swal(
                                    'Error',
                                    result.errors.join("\n"),
                                    'error'
                                );
                            }

                            btn.val(oldBtnHtml);
                            btn.attr('disabled',false);

                        });
                    });
                });
            </script>

            <h2>ReliableSite users</h2>

            <form method="POST" action="<?php echo $pageLink; ?>">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel">Search:</td>
                            <td class="fieldarea">
                                <select class="form-control input-250 input-inline" name="filterField">
                                    <option value="">--Please Select--</option>
                                    <option value="Username" <?php if($filterField=='Username'){ echo "selected"; } ?>>Username</option>
                                    <option value="EmailAddress" <?php if($filterField=='EmailAddress'){ echo "selected"; } ?>>Email Address</option>
                                </select>
                                <input type="text" class="form-control input-250 input-inline" name="search" autocomplete="off" value="<?php echo $search ?>">

                                <input type="submit" value="Search" class="btn btn-primary">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </form>



            <?php


            if(empty($errors)){
                ?>


                <table class="datatable" width="100%">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>ReliableSite user</th>
                            <th>Email</th>
                            <th>WHMCS client</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(count($customersData) > 0){
                                $no = 1;
                                foreach($customersData as $customerData){
                                    ?>
                                    <tr>
                                        <td class="text-right"><?php echo $no; ?></td>
                                        <td class="text-center"><?php echo $customerData['rsUserName']; ?></td>
                                        <td class="text-center"><?php echo $customerData['rsEmailAddress']; ?></td>
                                        <td class="text-center">
                                            <?php
                                                if(!empty($customerData['clientId'])){
                                                    echo '<a href="clientssummary.php?userid='.$customerData['clientId'].'">'.$customerData['clientName'].' (#'.$customerData['clientId'].')</a>';
                                                }
                                                ?>
                                        </td>
                                        <td class="text-center">
                                            <?php echo '<a href="'.$modulelink.'&action=managecustomer&rsuid='.$customerData['rsUserId'].'" class="btn btn-primary btn-sm">Manage user</a>'; ?>
                                            <?php echo '<a href="javascript:deleteUser('.$customerData['rsUserId'].',\''.$customerData['rsUserName'].'\')" class="btn btn-primary btn-sm">Delete</a>'; ?>
                                        </td>
                                    </tr>
                                    <?php
                                    $no++;
                                }
                            }
                            else{
                                ?>
                                    <tr>
                                        <td class="text-center" colspan="5">No Data Found</td>
                                    </tr>
                                <?php
                            }
                        ?>

                    </tbody>
                </table>
                <ul class="pager">
                    <li class="previous"><a href="<?php echo $pageLink; ?>&page=<?php echo $prevPage; ?>">« Previous Page</a></li>
                    <li class=""><a href="javascript:void();">Page <?php echo $page; ?></a></li>
                    <li class="next"><a href="<?php echo $pageLink; ?>&page=<?php echo $nextPage; ?>">Next Page »</a></li>
                </ul>
                <!-- Confirm Box -->
                <div class="modal fade" id="deleteUserConfirmModal" tabindex="-1" role="dialog" aria-labelledby="deleteUserConfirmModalLabel" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content panel panel-primary">
                            <div class="modal-header panel-heading">
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                                <h4 class="modal-title" id="deleteUserConfirmLabel">Are you sure?</h4>
                            </div>
                            <div class="modal-body panel-body">
                                Are you sure you want to delete customer?
                            </div>
                            <div class="modal-footer panel-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary" id="btnDeleteUser">OK</button>
                            </div>
                        </div>
                    </div>
                </div>
                <script type="text/javascript">
                    jQuery(document).ready(function(){
                        jQuery("button#btnDeleteUser").click(function(e){

                            url = "<?php echo $modulelink ?>&action=deletecustomer";
                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Deleting...');

                            var rsUserId = btn.attr('data-rsuserid');
                            var rsUsername = btn.attr('data-rsusername');

                            $.ajax({
                                url : url,
                                method : "post",
                                data : {rsUserId : rsUserId, rsUsername : rsUsername}
                            }).done(function (result) {
                                if(result.success == 1){

                                    swal({
                                            title: "Success",
                                            text: "User deleted successfully!",
                                            type: "success"
                                        },
                                        function(){
                                            location.reload();
                                        }
                                    );

                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                                $('#deleteUserConfirmModal').modal('hide');

                            });
                        });
                    });
                    function deleteUser(rsUserId, rsUsername){
                        jQuery("button#btnDeleteUser").attr('data-rsuserid', rsUserId);
                        jQuery("button#btnDeleteUser").attr('data-rsusername', rsUsername);
                        jQuery('#deleteUserConfirmModal').modal('show');
                    }
                </script>
                <?php
            }
            else{
                ?>
                <div class="alert alert-danger"><?php echo $errors[0]; ?></div>
                <?php
            }

        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function managecustomer($vars){
        try{
            global $CONFIG;
            // Get common module parameters
            $systemUrl = $CONFIG['SystemURL'];
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $page = 1;

            $rsUserId = isset($_REQUEST['rsuid']) ? $_REQUEST['rsuid'] : '';
            $filterField = 'UserId';

            /*get all customer*/
            $apiObj = rs_getAPIObj();
            $getCustomerResp = $apiObj->getCustomers($page, $rsUserId, $filterField);

            if($getCustomerResp['success'] != true){
                $errors = $getCustomerResp['errors'];
            }
            else if(isset($getCustomerResp['data'][0])){
               $customer = $getCustomerResp['data'][0];

               /*get current customer is linked or not*/
               $isAssigned = false;

               $assignedUser = Capsule::table("mod_reliablesite_customers")
                        ->select('rsUserId', 'tblclients.firstname', 'tblclients.lastname', 'tblclients.email')
                        ->join('tblclients', 'tblclients.id','=', 'mod_reliablesite_customers.clientId')
                            ->where('rsUserId',$customer['userId'])
                            ->first();

                if($assignedUser){
                    $isAssigned = true;
                }

                if($isAssigned == false){
                    /*get customer list which is not linked up*/
                    $whmcsUsers = Capsule::table("tblclients")->select('tblclients.id',
                        'tblclients.firstname',
                        'tblclients.lastname',
                        'tblclients.email')->whereNotIn('tblclients.id',function($query) {
                            $query->select('clientId')->from('mod_reliablesite_customers');
                        })
                        ->orderBy('tblclients.firstname')
                        ->get();
                }

            }
            else{
                $errors[] = "Customer not found";
            }


            ?>
            <?php echo rs_adminNavTabs($modulelink, 'customers'); ?>
            <?php
            if(empty($errors)){
                ?>
                <h2>Update Customer (ReliableSite)</h2>
                <form id="rsUpdateCustomer" method="post" action="<?php echo $modulelink ?>&action=updatecustomer">
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel">User Name</td>
                                <td class="fieldarea">
                                    <input type="text" class="form-control input-250 input-inline" name="username" value="<?php echo $customer['userName']; ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td class="fieldlabel">Email</td>
                                <td class="fieldarea">
                                    <input type="text" class="form-control input-250 input-inline" name="email" value="<?php echo $customer['emailAddress']; ?>">
                                </td>
                            </tr>
                            <tr>
                                <td class="fieldlabel"><?php echo $LANG['password.Label']; ?></td>
                                <td class="fieldarea">
                                    <input type="text" class="form-control input-250 input-inline" name="password" id="inputPassword" autocomplete="off" value="">
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="btn-container">
                        <input type="submit" id="btnUpdateCusomer" value="Update Customer" class="btn btn-primary">
                    </div>
                </form>
                <script type="text/javascript">
                    jQuery(document).ready(function(){
                        jQuery("form#rsUpdateCustomer").submit(function(e){
                            e.preventDefault();

                            var btn = jQuery("form#rsUpdateCustomer input#btnUpdateCusomer");

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Updating...');

                            var url = jQuery(this).attr('action');
                            var data = jQuery(this).serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){
                                    swal({
                                            title: "Success",
                                            text: "Customer updated successfully!",
                                            type: "success"
                                        }
                                    );
                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });
                    });
                </script>
                <h2>Assign/Unassign Customer</h2>
                <form id="assignCustomer" method="post" action="<?php echo $modulelink ?>&action=assigncustomer">
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel">ReliableSite User Name</td>
                                <td class="fieldarea">
                                    <input type="hidden" name="rsUserId" value="<?php echo $customer['userId']; ?>" readonly>
                                    <input type="text" class="form-control input-250 input-inline" name="rsUserName" value="<?php echo $customer['userName']; ?>" readonly>
                                </td>
                            </tr>
                            <tr>
                                <td class="fieldlabel">WHMCS Customer</td>
                                <td class="fieldarea">
                                    <?php if($isAssigned == true){
                                        ?>
                                        <input type="text" class="form-control input-250 input-inline" name="username" value="<?php echo "{$assignedUser->firstname} {$assignedUser->lastname} ($assignedUser->email)" ?>" readonly>
                                        <?php

                                    }
                                    else{
                                        ?>
                                        <script src="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/js/select2.full.min.js"></script>
                                        <link rel="stylesheet" type="text/css" href="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/css/select2.min.css">
                                        <select class="form-control input-250" name="clientId">
                                            <option value="">Please Select</option>
                                            <?php
                                                foreach ($whmcsUsers as $whmcsUser){
                                                    echo "<option value='{$whmcsUser->id}'>{$whmcsUser->firstname} {$whmcsUser->lastname} ($whmcsUser->email)</option>";
                                                }
                                            ?>
                                        </select>
                                        <script>
                                            jQuery(document).ready(function(){
                                                jQuery('select[name="clientId"]').select2();
                                            })
                                        </script>
                                        <?php
                                        }
                                        ?>
                                </td>
                            </tr>

                        </tbody>
                    </table>
                    <div class="btn-container">
                    <?php if($isAssigned == true){
                        ?>
                        <input type="button" onclick="unAssignCustomer(this)";  value="Unassign Customer" class="btn btn-primary">
                        <?php
                    }
                    else{
                        ?>
                        <input type="submit" id="btnAssignCustomer" value="Assign Customer" class="btn btn-primary">
                        <?php
                    }
                    ?>
                    </div>
                </form>
                <!-- Confirm Box -->
                <div class="modal fade" id="unassignConfirmModal" tabindex="-1" role="dialog" aria-labelledby="unassignConfirmModalLabel" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content panel panel-primary">
                            <div class="modal-header panel-heading">
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                                <h4 class="modal-title" id="unassignConfirmLabel">Are you sure?</h4>
                            </div>
                            <div class="modal-body panel-body">
                                Are you sure you want to un-assign customer?
                            </div>
                            <div class="modal-footer panel-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary" id="btnUnassignCustomer">OK</button>
                            </div>
                        </div>
                    </div>
                </div>
                <script type="text/javascript">
                    jQuery(document).ready(function(){
                        jQuery("form#assignCustomer input#btnAssignCustomer").click(function(e){
                            e.preventDefault();

                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Updating...');

                            var url = jQuery("form#assignCustomer").attr('action');
                            var data = jQuery("form#assignCustomer").serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){
                                    swal({
                                            title: "Success",
                                            text: "Customer Linked successfully!",
                                            type: "success"
                                        },
                                        function(){
                                            location.reload();
                                        }

                                    );
                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });

                        jQuery("button#btnUnassignCustomer").click(function(e){

                            url = "<?php echo $modulelink ?>&action=unassigncustomer";
                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('UnAssigning...');

                            var data = jQuery("form#assignCustomer").serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){

                                    swal({
                                            title: "Success",
                                            text: "Customer un-assigned successfully!",
                                            type: "success"
                                        },
                                        function(){
                                            location.reload();
                                        }
                                    );

                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                                $('#unassignConfirmModal').modal('hide');

                            });
                        });

                    });
                    function unAssignCustomer(e){
                        jQuery('#unassignConfirmModal').modal('show');
                    }
                </script>
                <?php
            }
            else{
                ?>
                <div class="alert alert-danger"><?php echo $errors[0]; ?></div>
                <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function servers($vars)
    {

        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];


            $servers = [];
            $rsServerIds = [];
            $serversData = [];

            $page = isset($_REQUEST['page']) ? $_REQUEST['page'] : 1;
            $showReassignServer = isset($_REQUEST['showReassignServer']) ? $_REQUEST['showReassignServer'] : "true";
            $search = isset($_REQUEST['search']) ? $_REQUEST['search'] : '';
            $filterField = isset($_REQUEST['filterField']) ? $_REQUEST['filterField'] : '';

            $pageLink = $modulelink.'&action=servers';
            if(!empty($search) && !empty($filterField)){
                $pageLink .= '&filterField='.$filterField.'&search='.$search;
            }

            if(!empty($showReassignServer)){
                $pageLink .= '&showReassignServer='.$showReassignServer;
            }

            $prevPage = $page - 1 ;
            if($page == 1){
                $prevPage = 1;
            }
            $nextPage = $page + 1 ;

            /*get all servers*/
            $apiObj = rs_getAPIObj();
            $getServersResp = $apiObj->getServers($page, $showReassignServer, $search, $filterField);

            if($getServersResp['success'] != true){
                $errors = $getServersResp['errors'];
            }
            else{
                $servers = $getServersResp['data'];
            }

            foreach($servers as $server){
                $rsServerId = $server['serverId'];
                $serversData[$rsServerId] = [
                    'rsServerId' => $rsServerId,
                    'rsServerLabel' => $server['serverLabel'],
                    'rsStatus' => $server['status'],
                    'userId' => 0,
                    'userFirstName' => '',
                    'userLastName' => '',
                    'packageId' => 0,
                    'packageName' => '-',
                    'hostingId' => 0,
                ];

                $rsServerIds[] = $rsServerId;
            }

            /*get Reliable site customer list*/
            $rsOrders = Capsule::table('tblhosting AS a')
                ->select(
                        'a.id as hostingId',
                        'a.packageid',
                        'a.regdate',
                        'c.name as packageName',
                        'b.rsServerId',
                        'b.rsServerName',
                        'd.id as clientId',
                        'd.firstname',
                        'd.lastname',
                        'd.email',
                        'e.rsUserName'
                    )
                ->leftJoin('mod_reliablesite_orders as b', 'b.hostingId','=', 'a.id')
                ->leftJoin('tblproducts AS c','c.id','=','a.packageid')
                ->leftJoin('tblclients AS d','d.id','=','a.userId')
                ->leftJoin('mod_reliablesite_customers AS e','e.clientId','=','d.id')
                ->where('c.servertype','autorelease')
                ->whereIn('b.rsServerId', $rsServerIds)
                ->orderBy('a.regdate', 'desc')
                ->get();

            /*add order information if available in server data*/
            foreach ($rsOrders as $rsOrder){

                $rsServerId = $rsOrder->rsServerId;
                if(isset($serversData[$rsServerId])){
                    $serversData[$rsServerId]['userId'] = $rsOrder->clientId;
                    $serversData[$rsServerId]['userFirstName'] = $rsOrder->firstname;
                    $serversData[$rsServerId]['userLastName'] = $rsOrder->lastname;
                    $serversData[$rsServerId]['packageId'] = $rsOrder->packageid;
                    $serversData[$rsServerId]['packageName'] = $rsOrder->packageName;
                    $serversData[$rsServerId]['hostingId'] = $rsOrder->hostingId;
                }
            }

            ?>

            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>

            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               else{
                ?>


                <h2>Manage servers</h2>
                <form method="POST" action="<?php echo $pageLink; ?>">
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel">Search By:</td>
                                <td class="fieldarea">
                                    <select class="form-control input-250 input-inline" name="filterField">
                                        <option value="">--Please Select--</option>
                                        <option value="ServerLabel" <?php if($filterField=='ServerLabel'){ echo "selected"; } ?>>Server Name</option>
                                    </select>
                                    <input type="text" class="form-control input-250 input-inline" name="search" autocomplete="off" value="<?php echo $search ?>">
                                    <label class="font-weight-normal">Show Reassigned Servers:</label>
                                    <select class="form-control input-250 input-inline" name="showReassignServer">
                                        <option value="true" <?php if($showReassignServer=='true'){ echo "selected"; } ?>>Yes</option>
                                        <option value="false" <?php if($showReassignServer=='false'){ echo "selected"; } ?>>No</option>
                                    </select>
                                    <input type="submit" value="Search" class="btn btn-primary">

                                </td>

                            </tr>
                        </tbody>
                    </table>
                </form>
                <table class="datatable" width="100%">
                    <thead>
                        <tr>
                            <th><?php echo $LANG['serverName.Label']; ?></th>
                            <th>WHMCS service #</th>
                            <th><?php echo $LANG['productName.Label']; ?></th>
                            <th><?php echo $LANG['customer.Label']; ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php

                            foreach($serversData as $server){
                                ?>
                                <tr>
                                    <td class="text-center"><?php echo  $server['rsServerLabel'].' (' .$server['rsServerId'].')'; ?></td>
                                    <td class="text-right">
                                        <?php if(!empty($server['hostingId'])){ ?>
                                            <a href="clientsservices.php?userid=<?php echo $server['userId'] ?>&id=<?php echo $server['hostingId'] ?>" target="_blank"><?php echo $server['hostingId']; ?></a>
                                        <?php } ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if(!empty($server['packageId'])){ ?>
                                        <a href="configproducts.php?action=edit&id=<?php echo $server['packageId'] ?>" target="_blank"><?php echo $server['packageName']; ?></a>
                                        <?php } ?>
                                    </td>

                                    <td class="text-center">
                                        <?php if(!empty($server['userId'])){ ?>
                                        <a href="clientssummary.php?userid=<?php echo $server['userId']; ?>" target="_blank"><?php echo $server['userFirstName'].' '.$server['userLastName']; ?></a>
                                        <?php } ?>
                                    </td>


                                    <td class="text-center">
                                        <?php
                                        echo '<a href="'.$modulelink.'&action=manageserver&rsid='.$server['rsServerId'].'" class="btn btn-primary btn-sm">'.$LANG['manageServer.Label'].'</a>';

                                        ?>
                                    </td>
                                </tr>
                                <?php
                            }
                        ?>

                    </tbody>
                </table>
                <ul class="pager">
                    <li class="previous"><a href="<?php echo $pageLink?>&page=<?php echo $prevPage; ?>">« Previous Page</a></li>
                    <li class=""><a href="javascript:void();">Page <?php echo $page; ?></a></li>
                    <li class="next"><a href="<?php echo $pageLink; ?>&page=<?php echo $nextPage; ?>">Next Page »</a></li>
                </ul>
            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    /**
     * Pending Orders tab — WHMCS services awaiting fulfillment (autorelease
     * products in Pending status with no ReliableSite server assigned). From
     * here an admin can create the equivalent order via the Order API, or assign
     * an existing server (bypassing the Order API) using the proven assign flow.
     */
    public function pendingorders($vars)
    {
        try{
            global $CONFIG;
            $systemUrl = $CONFIG['SystemURL'];
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $defaultPaymentMethod = rsGetSettings('order_default_payment_method');

            // Pending, unassigned autorelease services. A service stays on this
            // list until a ReliableSite server is actually assigned to it
            // (a mod_reliablesite_orders row). Creating an Order API order does
            // NOT remove it — the order is placed but no server exists yet, so
            // the submission is shown on the row instead.
            $pending = Capsule::table('tblhosting AS h')
                ->select(
                    'h.id as hostingId',
                    'h.packageid',
                    'h.domain',
                    'h.billingcycle',
                    'h.domainstatus',
                    'h.regdate',
                    'p.name as packageName',
                    'c.id as clientId',
                    'c.firstname',
                    'c.lastname',
                    'c.email',
                    'cust.rsUserName',
                    'sync.inventory_id as inventoryId',
                    's.id as submissionId',
                    's.status as submissionStatus',
                    's.rsOrderId',
                    's.rsInvoiceId',
                    's.lastError'
                )
                ->join('tblproducts AS p', 'p.id', '=', 'h.packageid')
                ->leftJoin('tblclients AS c', 'c.id', '=', 'h.userid')
                ->leftJoin('mod_reliablesite_customers AS cust', 'cust.clientId', '=', 'c.id')
                ->leftJoin('mod_reliablesite_sync AS sync', 'sync.product_id', '=', 'h.packageid')
                ->leftJoin('mod_reliablesite_orders AS o', 'o.hostingId', '=', 'h.id')
                ->leftJoin('mod_reliablesite_order_submissions AS s', 's.hostingId', '=', 'h.id')
                ->where('p.servertype', 'autorelease')
                ->where('h.domainstatus', 'Pending')
                ->whereNull('o.id')
                ->orderBy('h.regdate', 'desc')
                ->get();

            // Servers available to assign (first page of reassignable inventory)
            // for the "Assign Existing Server" picker.
            $assignServers = [];
            try{
                $apiObj = rs_getAPIObj();
                $getServersResp = $apiObj->getServers(1, 'true', '', '');
                if(!empty($getServersResp['success']) && is_array($getServersResp['data'])){
                    foreach($getServersResp['data'] as $srv){
                        $assignServers[] = [
                            'serverId' => $srv['serverId'],
                            'serverLabel' => $srv['serverLabel'],
                        ];
                    }
                }
            }
            catch (Exception $e){
                // Non-fatal — the picker just renders empty with a hint.
            }

            ?>
            <?php echo rs_adminNavTabs($modulelink, 'pendingorders'); ?>

            <script src="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/js/select2.full.min.js"></script>
            <link rel="stylesheet" type="text/css" href="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/css/select2.min.css">

            <h2>Pending Orders</h2>
            <div class="alert alert-info">
                <strong>WHMCS services without assigned servers appear below.</strong>
                <ul style="margin:8px 0 0;padding-left:20px;">
                    <li><strong>Place ReliableSite order</strong> submits a new order to your ReliableSite account.</li>
                    <li><strong>Assign existing server</strong> attaches one already in your inventory; it does not place an order.</li>
                    <li>A submitted order remains here until a server is assigned to the WHMCS service.</li>
                </ul>
                <?php if(empty($defaultPaymentMethod)){ ?>
                    <p style="margin:8px 0 0;">Tip: set a default payment method under Products / Settings to pre-fill it here.</p>
                <?php } ?>
            </div>

            <table class="datatable" width="100%">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Product</th>
                        <th>Hostname</th>
                        <th>Customer</th>
                        <th class="text-center">ReliableSite user</th>
                        <th>Billing Cycle</th>
                        <th class="text-center">Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($pending->isEmpty()){ ?>
                        <tr><td colspan="8" class="text-center">No services are awaiting server assignment.</td></tr>
                    <?php } ?>
                    <?php foreach($pending as $row){
                        $custName = trim($row->firstname . ' ' . $row->lastname);
                        $hasRsCustomer = !empty($row->rsUserName);
                        $isSynced = !empty($row->inventoryId);
                        $alreadySubmitted = ($row->submissionStatus === 'submitted');
                        ?>
                        <tr>
                            <td>
                                <a href="clientsservices.php?userid=<?php echo $row->clientId; ?>&id=<?php echo $row->hostingId; ?>" target="_blank">#<?php echo $row->hostingId; ?></a>
                            </td>
                            <td>
                                <?php if(!empty($row->packageid)){ ?>
                                    <a href="configproducts.php?action=edit&id=<?php echo $row->packageid; ?>" target="_blank"><?php echo htmlspecialchars($row->packageName); ?></a>
                                <?php } else { echo htmlspecialchars($row->packageName); } ?>
                                <?php if(!$isSynced){ ?>
                                    <br><span class="label label-warning" title="This product is not synced from ReliableSite inventory.">Not synced</span>
                                <?php } ?>
                            </td>
                            <td><?php echo htmlspecialchars($row->domain); ?></td>
                            <td>
                                <?php if(!empty($row->clientId)){ ?>
                                    <a href="clientssummary.php?userid=<?php echo $row->clientId; ?>" target="_blank"><?php echo htmlspecialchars($custName !== '' ? $custName : $row->email); ?></a>
                                <?php } else { echo '-'; } ?>
                            </td>
                            <td class="text-center">
                                <?php if($hasRsCustomer){ ?>
                                    <span title="Linked: <?php echo htmlspecialchars($row->rsUserName, ENT_QUOTES); ?>"><i class="fa fa-check text-success" aria-hidden="true"></i> Linked</span>
                                <?php } else { ?>
                                    <span title="One is created automatically when you assign a server."><i class="fa fa-times text-muted" aria-hidden="true"></i> Not linked</span>
                                <?php } ?>
                            </td>
                            <td><?php echo htmlspecialchars($row->billingcycle); ?></td>
                            <td class="text-center">
                                <?php if($alreadySubmitted){ ?>
                                    <span class="label label-success">Order Submitted</span>
                                    <div><small class="text-muted">
                                        RS Order #<?php echo (int)$row->rsOrderId; ?><?php if(!empty($row->rsInvoiceId)){ ?> &middot; Invoice #<?php echo (int)$row->rsInvoiceId; ?><?php } ?>
                                        <br>Awaiting server assignment
                                    </small></div>
                                <?php } elseif($row->submissionStatus === 'failed'){ ?>
                                    <span class="label label-danger" title="<?php echo htmlspecialchars($row->lastError); ?>">Failed — retry</span>
                                <?php } else { ?>
                                    <span class="label label-default">New</span>
                                <?php } ?>
                            </td>
                            <td class="text-right">
                                <button type="button" class="btn btn-success btn-sm rs-create-order"
                                    data-hostingid="<?php echo $row->hostingId; ?>"
                                    data-productid="<?php echo (int)$row->inventoryId; ?>"
                                    data-product="<?php echo htmlspecialchars($row->packageName, ENT_QUOTES); ?>"
                                    data-billing="<?php echo htmlspecialchars($row->billingcycle, ENT_QUOTES); ?>"
                                    data-hostname="<?php echo htmlspecialchars($row->domain, ENT_QUOTES); ?>"
                                    <?php if(!$isSynced){ echo 'disabled title="Product not synced"'; } elseif($alreadySubmitted){ echo 'disabled title="Order already submitted — awaiting server assignment"'; } ?>>
                                    <i class="fa fa-paper-plane"></i> <?php echo $alreadySubmitted ? 'Order Submitted' : 'Place ReliableSite order'; ?>
                                </button>
                                <button type="button" class="btn btn-primary btn-sm rs-assign-server"
                                    data-hostingid="<?php echo $row->hostingId; ?>"
                                    data-hasrscustomer="<?php echo $hasRsCustomer ? '1' : '0'; ?>">
                                    <i class="fa fa-server"></i> <?php echo $LANG['assignExistingServer.Label']; ?>
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>

            <!-- Create Order Modal -->
            <div class="modal fade" id="createOrderModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content panel panel-primary">
                        <div class="modal-header panel-heading">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title">Place ReliableSite order</h4>
                        </div>
                        <form id="rsCreateOrderForm" method="post" action="<?php echo $modulelink ?>&action=createorder">
                            <div class="modal-body panel-body">
                                <input type="hidden" name="hostingId" id="co_hostingId" value="">
                                <input type="hidden" name="configurationId" id="co_configurationId" value="">
                                <table class="table table-condensed">
                                    <tr><td><strong>Product</strong></td><td id="co_product">-</td></tr>
                                    <tr><td><strong>Billing Cycle</strong></td><td id="co_billing">-</td></tr>
                                    <tr><td><strong>Hostname</strong></td><td id="co_hostname">-</td></tr>
                                </table>
                                <div class="form-group">
                                    <label for="co_paymentMethod">Payment Method</label>
                                    <select class="form-control" name="paymentMethod" id="co_paymentMethod">
                                        <option value="">Loading…</option>
                                    </select>
                                    <span class="help-block" id="co_paymentMethod_help">Gateway used for this order in your ReliableSite account.</span>
                                </div>
                                <div class="form-group">
                                    <label for="co_promoCode">Reseller Promo Code <small class="text-muted">(optional)</small></label>
                                    <input type="text" class="form-control" name="promoCode" id="co_promoCode" autocomplete="off" placeholder="Auto-applied when available">
                                    <span class="help-block" id="co_promo_help">Checking for a reseller promo…</span>
                                    <select class="form-control" id="co_promoSelect" style="display:none; margin-top:8px;">
                                        <option value="">-- Select the matching reseller configuration --</option>
                                    </select>
                                </div>
                                <div class="alert alert-warning" id="co_warning" style="display:none;"></div>
                            </div>
                            <div class="modal-footer panel-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-success" id="btnCreateOrder"><i class="fa fa-paper-plane"></i> Place order</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Assign Server Modal -->
            <div class="modal fade" id="assignServerModal" tabindex="-1" role="dialog" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content panel panel-primary">
                        <div class="modal-header panel-heading">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title">Assign Existing Server</h4>
                        </div>
                        <form id="rsAssignServerForm" method="post" action="<?php echo $modulelink ?>&action=assignserver">
                            <div class="modal-body panel-body">
                                <input type="hidden" name="hostingId" id="as_hostingId" value="">
                                <div class="alert alert-info" id="as_noCustomer" style="display:none;">
                                    This client has no linked ReliableSite customer yet &mdash; one will be created automatically when you assign the server.
                                </div>
                                <div class="form-group">
                                    <label for="as_serverId">ReliableSite Server</label>
                                    <select class="form-control" name="serverId" id="as_serverId">
                                        <option value="">-- Select a server --</option>
                                        <?php foreach($assignServers as $srv){ ?>
                                            <option value="<?php echo htmlspecialchars($srv['serverId'], ENT_QUOTES); ?>"><?php echo htmlspecialchars($srv['serverLabel'] . ' (' . $srv['serverId'] . ')'); ?></option>
                                        <?php } ?>
                                    </select>
                                    <span class="help-block">Only servers already in your ReliableSite inventory are listed. This bypasses the Order API.</span>
                                </div>
                            </div>
                            <div class="modal-footer panel-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary" id="btnAssignServer"><i class="fa fa-server"></i> Assign Server</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <script type="text/javascript">
                jQuery(document).ready(function(){
                    var modulelink = "<?php echo $modulelink ?>";
                    var defaultPaymentMethod = "<?php echo htmlspecialchars($defaultPaymentMethod, ENT_QUOTES); ?>";

                    jQuery('#as_serverId').select2({ dropdownParent: jQuery('#assignServerModal') });

                    // ---- Create Order modal ----
                    jQuery('.rs-create-order').on('click', function(){
                        var btn = jQuery(this);
                        jQuery('#co_hostingId').val(btn.data('hostingid'));
                        jQuery('#co_configurationId').val('');
                        jQuery('#co_product').text(btn.data('product'));
                        jQuery('#co_billing').text(btn.data('billing'));
                        jQuery('#co_hostname').text(btn.data('hostname'));
                        jQuery('#co_warning').hide().text('');
                        jQuery('#co_promoCode').val('');
                        jQuery('#co_promoSelect').hide().empty();

                        var productId = btn.data('productid');
                        var hostingId = btn.data('hostingid');

                        // Load payment methods
                        var pmSelect = jQuery('#co_paymentMethod');
                        pmSelect.html('<option value="">Loading…</option>');
                        jQuery.ajax({
                            url: modulelink + '&action=getpaymentmethods',
                            method: 'get',
                            data: { productId: productId }
                        }).done(function(res){
                            pmSelect.empty();
                            if(res.success == 1 && res.paymentMethods.length){
                                jQuery.each(res.paymentMethods, function(i, pm){
                                    var sel = (pm.module === defaultPaymentMethod) ? 'selected' : '';
                                    pmSelect.append(jQuery('<option>', { value: pm.module, text: pm.displayName, selected: sel ? true : false }));
                                });
                            } else {
                                pmSelect.append(jQuery('<option>', { value: '', text: 'No payment methods returned' }));
                                if(res.errors && res.errors.length){
                                    jQuery('#co_warning').text(res.errors.join("\n")).show();
                                }
                            }
                        });

                        // Load reseller promo
                        var promoHelp = jQuery('#co_promo_help');
                        promoHelp.text('Checking for a reseller promo…');
                        jQuery.ajax({
                            url: modulelink + '&action=getresellerpromos',
                            method: 'get',
                            data: { hostingId: hostingId }
                        }).done(function(res){
                            var resolved = res.resolved;
                            if(resolved && resolved.available && resolved.promoCode && !resolved.needsSelection){
                                jQuery('#co_promoCode').val(resolved.promoCode);
                                jQuery('#co_configurationId').val(resolved.configurationId || '');
                                var priceTxt = (resolved.salePrice != null) ? (' — reseller price $' + resolved.salePrice + '/mo') : '';
                                promoHelp.text('Reseller promo auto-applied' + priceTxt + '.');
                            } else if(resolved && resolved.needsSelection && res.promoCodes && res.promoCodes.length){
                                promoHelp.text('Select the reseller configuration that matches this product to apply its promo.');
                                var sel = jQuery('#co_promoSelect');
                                sel.empty().append(jQuery('<option>', { value: '', text: '-- Select reseller configuration --' }));
                                jQuery.each(res.promoCodes, function(i, pc){
                                    var label = 'Config ' + pc.configurationId + ' — ' + pc.promoCode + ' ($' + pc.salePrice + '/mo)';
                                    sel.append(jQuery('<option>', { value: pc.promoCode, text: label, 'data-config': pc.configurationId }));
                                });
                                sel.show();
                            } else if(res.errors && res.errors.length){
                                promoHelp.text(res.errors.join(' '));
                            } else {
                                promoHelp.text('No reseller promo found; the order will use regular pricing. You may enter one manually.');
                            }
                        });

                        jQuery('#createOrderModal').modal('show');
                    });

                    // When a reseller configuration is picked from the list
                    jQuery('#co_promoSelect').on('change', function(){
                        var opt = jQuery(this).find('option:selected');
                        jQuery('#co_promoCode').val(jQuery(this).val());
                        jQuery('#co_configurationId').val(opt.data('config') || '');
                    });

                    jQuery('#rsCreateOrderForm').submit(function(e){
                        e.preventDefault();
                        var btn = jQuery('#btnCreateOrder');
                        btn.attr('disabled', true);
                        var oldHtml = btn.html();
                        btn.html('Creating…');

                        jQuery.ajax({
                            url: jQuery(this).attr('action'),
                            method: 'post',
                            data: jQuery(this).serialize()
                        }).done(function(result){
                            if(result.success == 1){
                                jQuery('#createOrderModal').modal('hide');
                                swal({ title: 'Success', text: 'Order created successfully at ReliableSite.', type: 'success' }, function(){ location.reload(); });
                            } else {
                                swal('Error', result.errors.join("\n"), 'error');
                            }
                            btn.html(oldHtml);
                            btn.attr('disabled', false);
                        }).fail(function(){
                            swal('Error', 'The request failed. Please try again.', 'error');
                            btn.html(oldHtml);
                            btn.attr('disabled', false);
                        });
                    });

                    // ---- Assign Server modal ----
                    jQuery('.rs-assign-server').on('click', function(){
                        var btn = jQuery(this);
                        jQuery('#as_hostingId').val(btn.data('hostingid'));
                        jQuery('#as_serverId').val('').trigger('change');
                        if(btn.data('hasrscustomer') == 0){
                            jQuery('#as_noCustomer').show();
                        } else {
                            jQuery('#as_noCustomer').hide();
                        }
                        jQuery('#assignServerModal').modal('show');
                    });

                    jQuery('#rsAssignServerForm').submit(function(e){
                        e.preventDefault();
                        var btn = jQuery('#btnAssignServer');
                        if(!jQuery('#as_serverId').val()){
                            swal('Error', 'Please select a server.', 'error');
                            return;
                        }
                        btn.attr('disabled', true);
                        var oldHtml = btn.html();
                        btn.html('Assigning…');

                        jQuery.ajax({
                            url: jQuery(this).attr('action'),
                            method: 'post',
                            data: jQuery(this).serialize()
                        }).done(function(result){
                            if(result.success == 1){
                                jQuery('#assignServerModal').modal('hide');
                                swal({ title: 'Success', text: 'Server assigned successfully.', type: 'success' }, function(){ location.reload(); });
                            } else {
                                swal('Error', result.errors.join("\n"), 'error');
                            }
                            btn.html(oldHtml);
                            btn.attr('disabled', false);
                        }).fail(function(){
                            swal('Error', 'The request failed. Please try again.', 'error');
                            btn.html(oldHtml);
                            btn.attr('disabled', false);
                        });
                    });
                });
            </script>
            <?php
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in pendingorders {$e->getMessage()} ");
        }
    }

    public function nullroutes($vars)
    {
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];
            $nullRoutes = [];

            $page = isset($_REQUEST['page']) ? $_REQUEST['page'] : 1;

            $searchIP = isset($_REQUEST['searchIP']) ? $_REQUEST['searchIP'] : '';
            $onlyActive = isset($_REQUEST['onlyActive']) ? $_REQUEST['onlyActive'] : "true";

            $pageLink = $modulelink.'&action=nullroutes';
            if(!empty($searchIP)){
                $pageLink .= '&searchIP='.$searchIP;
            }

            if(!empty($onlyActive)){
                $pageLink .= '&onlyActive='.$onlyActive;
            }

            $prevPage = $page - 1 ;
            if($page == 1){
                $prevPage = 1;
            }
            $nextPage = $page + 1 ;

            /*get all routes*/
            $apiObj = rs_getAPIObj();
            $getNullRouteResp = $apiObj->getNullRoutes($page, $searchIP, $onlyActive);

            if($getNullRouteResp['success'] != true){
                $errors = $getNullRouteResp['errors'];
            }
            else{
                $nullRoutes = $getNullRouteResp['data'];
            }


            ?>
            <?php echo rs_adminNavTabs($modulelink, 'nullroutes'); ?>
            <h2>Add Null Route</h2>

            <form id="rsAddNullRoute" method="GET" action="<?php echo $modulelink ?>&action=addnullroute">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel">IP Address:</td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250 input-inline" name="ipAddress" autocomplete="off" value="">
                            </td>
                            <td class="fieldlabel">Remove After:</td>
                            <td class="fieldarea input-150">
                                <input type="text" class="form-control" name="removeTime" value="">
                            </td>
                            <td class="fieldarea">
                                <select class="form-control input-250" name="removeTimeType">
                                    <option value="">Please Select</option>
                                    <option value="minute">Minute(s)</option>
                                    <option value="hour">Hour(s)</option>
                                    <option value="day">Day(s)</option>
                                    <option value="month">Month(s)</option>
                                </select>
                            </td>
                            <td class="fieldlabel">Allow Customer to Remove:</td>
                            <td class="fieldarea">
                                <select class="form-control input-250" name="resellerLock">
                                    <option value="">Please Select</option>
                                    <option value="true">Yes</option>
                                    <option value="false">No</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="btn-container">
                    <input type="submit" id="btnAddNullRoute" value="Add Null Route" class="btn btn-primary">
                </div>
            </form>



            <?php


            if(empty($errors)){
                ?>

                <h2>Manage Null Route</h2>
                <form method="POST" action="<?php echo $pageLink; ?>">
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel">Search By:</td>
                                <td class="fieldarea">
                                    <label class="font-weight-normal">IP:</label>
                                    <input type="text" class="form-control input-250 input-inline" name="searchIP" autocomplete="off" value="<?php echo $searchIP ?>">
                                    <label class="font-weight-normal">Only Active?:</label>
                                    <select class="form-control input-250 input-inline" name="onlyActive">
                                        <option value="true" <?php if($onlyActive=='true'){ echo "selected"; } ?>>Yes</option>
                                        <option value="false" <?php if($onlyActive=='false'){ echo "selected"; } ?>>No</option>
                                    </select>
                                    <input type="submit" value="Search" class="btn btn-primary">
                                </td>

                            </tr>
                        </tbody>
                    </table>
                </form>
                <table class="datatable" width="100%">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>IP Address</th>
                            <th>Server</th>
                            <th>Active</th>
                            <th>Description</th>
                            <th>Add Time</th></th>
                            <th>Remove Time</th>
                            <th>Scheduled Remove</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $no = 1;
                            foreach($nullRoutes as $nullRoute){
                                ?>
                                <tr>
                                    <td class="text-right"><?php echo $no; ?></td>
                                    <td class="text-center"><?php echo $nullRoute['nullRouteIP']; ?></td>
                                    <td class="text-center"><?php echo $nullRoute['server']; ?></td>
                                    <td class="text-center"><?php echo ($nullRoute['nullRouteActive'] == 1) ? '<span class="label active">Yes</span>' : '<span class="label inactive">No</span>'; ?></td>
                                    <td class="text-center"><?php echo $nullRoute['nullRouteDescription']; ?></td>
                                    <td class="text-center">
                                        <?php
                                        if(!empty($nullRoute['nullRouteAddTime'])){
                                            echo fromMySQLDate($nullRoute['nullRouteAddTime'], true, true);
                                        }
                                        ?>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        if(!empty($nullRoute['nullRouteRemoveTime'])){
                                            echo fromMySQLDate($nullRoute['nullRouteRemoveTime'], true, true);
                                        }
                                        ?>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                        if(!empty($nullRoute['scheduledRemove'])){
                                            echo fromMySQLDate($nullRoute['scheduledRemove'], true, true);
                                        }
                                        ?>
                                    </td>
                                    <td class="text-center">
                                        <?php
                                            echo  '<input type="button" value="Remove" onclick="removeNullRoute(this,\''.$nullRoute['nullRouteIP'].'\')" class="btn btn-primary">';
                                        ?>
                                    </td>
                                </tr>
                                <?php
                                $no++;
                            }
                        ?>

                    </tbody>
                </table>
                <ul class="pager">
                    <li class="previous"><a href="<?php echo $pageLink; ?>&page=<?php echo $prevPage; ?>">« Previous Page</a></li>
                    <li class=""><a href="javascript:void();">Page <?php echo $page; ?></a></li>
                    <li class="next"><a href="<?php echo $pageLink; ?>&page=<?php echo $nextPage; ?>">Next Page »</a></li>
                </ul>

                <script type="text/javascript">
                    function removeNullRoute(e, ip){
                        if (confirm("Are you sure you want to remove this null route?") == true) {
                            url = "<?php echo $modulelink ?>&action=removenullroute";

                            var btn = jQuery(e);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Removing...');

                            $.ajax({
                                url : url,
                                method : "post",
                                data : {ip : ip}
                            }).done(function (result) {
                                if(result.success == 1){

                                    swal({
                                            title: "Success",
                                            text: "Null Route removed successfully!",
                                            type: "success"
                                        },
                                        function(){
                                            location.reload();
                                        }
                                    );
                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });

                        }
                    }
                    jQuery(document).ready(function(){
                        jQuery("form#rsAddNullRoute").submit(function(e){
                            e.preventDefault();

                            var btn = jQuery("form#rsAddNullRoute input#btnAddNullRoute");

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Adding...');

                            var url = jQuery(this).attr('action');
                            var data = jQuery(this).serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){

                                    swal({
                                            title: "Success",
                                            text: "Successfully null routed!",
                                            type: "success"
                                        },
                                        function(){
                                            location.reload();
                                        }
                                    );

                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });
                    });
                </script>
                <?php
            }
            else{
                ?>
                <div class="alert alert-danger"><?php echo $errors[0]; ?></div>
                <?php
            }

        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function ddoshistory($vars)
    {
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];
            $ddosAttacks = [];

            $ipAddress = isset($_REQUEST['ipAddress']) ? $_REQUEST['ipAddress'] : '';
            $page = isset($_REQUEST['page']) ? $_REQUEST['page'] : 1;

            $prevPage = $page - 1 ;
            if($page == 1){
                $prevPage = 1;
            }
            $nextPage = $page + 1 ;

            /*get all DDos Attacks*/
            $apiObj = rs_getAPIObj();
            $getDDosAttacksResp = $apiObj->GetDDoSAttacks($page, $ipAddress);

            if($getDDosAttacksResp['success'] != true){
                $errors = $getDDosAttacksResp['errors'];
            }
            else{
                $ddosAttacks = $getDDosAttacksResp['data'];
            }


            ?>
            <?php echo rs_adminNavTabs($modulelink, 'ddoshistory'); ?>
            <h2>DDos History</h2>

            <form method="post" action="<?php echo $modulelink ?>&action=ddoshistory">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel">IP Address:</td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250 input-inline" name="ipAddress" autocomplete="off" value="<?php echo $ipAddress ?>">

                                <input type="submit" id="searchByIP" value="Search" class="btn btn-primary">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </form>



            <?php


            if(empty($errors)){
                ?>

                <h2>DDos History</h2>
                <table class="datatable" width="100%">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Target IP</th>
                            <th>Max PPS</th>
                            <th>Max BPS</th>
                            <th>Date Started</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            if(count($ddosAttacks) > 0){
                                $no = 1;
                                foreach($ddosAttacks as $ddosAttack){
                                    ?>
                                    <tr>
                                        <td class="text-right"><?php echo $no; ?></td>
                                        <td class="text-center"><?php echo $ddosAttack['targetIp']; ?></td>
                                        <td class="text-center"><?php echo $ddosAttack['maxPps']; ?></td>
                                        <td class="text-center"><?php echo $ddosAttack['maxBps']; ?></td>
                                        <td class="text-center"><?php echo date("m/d/Y H:i:s a", strtotime($ddosAttack['startTimeStamp'])); ?></td>
                                    </tr>
                                    <?php
                                    $no++;
                                }
                            }
                            else{
                                ?>
                                    <tr>
                                        <td class="text-center" colspan="5">No Data Found</td>
                                    </tr>
                                <?php
                            }
                        ?>

                    </tbody>
                </table>
                <ul class="pager">
                    <li class="previous"><a href="<?php echo $modulelink; ?>&action=ddoshistory&page=<?php echo $prevPage; ?>">« Previous Page</a></li>
                    <li class=""><a href="javascript:void();">Page <?php echo $page; ?></a></li>
                    <li class="next"><a href="<?php echo $modulelink; ?>&action=ddoshistory&page=<?php echo $nextPage; ?>">Next Page »</a></li>
                </ul>
                <?php
            }
            else{
                ?>
                <div class="alert alert-danger"><?php echo $errors[0]; ?></div>
                <?php
            }

        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function manageserver($vars){
        try{

            global $CONFIG;
            // Get common module parameters
            $systemUrl = $CONFIG['SystemURL'];
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : 0;
            $serverDetail = [];
            $ipAddressList = [];

            //get server details
            $apiObj = rs_getAPIObj();
            $getServerResp = $apiObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){
                $serverDetail = $getServerResp['data']['server'];
                $ipAddressList = $getServerResp['data']['ipAddressList'];

                /*get current server is linked with order or not*/
                $isAssigned = false;

                $assignedOrder = Capsule::table("mod_reliablesite_orders")
                        ->select('tblclients.email', 'mod_reliablesite_orders.hostingId','mod_reliablesite_orders.rsServerId')
                        ->join('tblhosting', 'tblhosting.id','=','mod_reliablesite_orders.hostingId')
                        ->join('tblclients','tblhosting.userId','=','tblclients.id')
                        ->where('rsServerId', $rsServerId)
                        ->first();

                if($assignedOrder){
                    $isAssigned = true;
                }

                if($isAssigned == false){
                    /*get customer list which is not linked up*/
                   /*get Reliable site order list*/
                    $unAssignedOrders = Capsule::table('tblhosting AS a')
                    ->select(
                            'a.id as hostingId',
                            'a.regdate',
                            'd.firstname',
                            'd.lastname',
                            'd.email'
                        )

                    ->leftJoin('tblproducts AS c','c.id','=','a.packageid')
                    ->leftJoin('tblclients AS d','d.id','=','a.userId')
                    ->join('mod_reliablesite_customers AS e','e.clientId','=','d.id')
                    ->whereNotIn('a.id',function($query) {
                        $query->select('mod_reliablesite_orders.hostingId')->from('mod_reliablesite_orders');
                    })
                    ->where('c.servertype','autorelease')
                    ->orderBy('a.regdate', 'desc')
                    ->get();
                }

            }
            else{
                $errors = $getServerResp['errors'];
            }



            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'manageserver'); ?>


            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               else{
            ?>
            <h2>Assign to WHMCS Product</h2>
            <div class="alert alert-info">
            Assign this server to an existing WHMCS product using the product ID. The product ID can be found in the URL when selecting a specific product/service under Clients > Products/Services. Only products/services with users linked to WHMCS users will be listed. To link users, use the Manage Users menu.
            </div>
            <form id="rsAssinServer" method="post" action="<?php echo $modulelink ?>&action=assignserver">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel"><?php echo $LANG['server.Label']; ?>:</td>
                            <td class="fieldarea">
                                <input  class="form-control input-250" type="hidden" name="serverId" value="<?php echo $rsServerId; ?>">
                                <input  class="form-control input-250" type="text" name="serverName" value="<?php echo $serverDetail['serverLabel']; ?>" readonly>
                            </td>
                            <td class="fieldlabel">WHMCS Product/Service ID:</td>
                            <td class="fieldarea">
                            <?php
                            if($isAssigned == true){
                                ?>
                                <input type="text" class="form-control input-250 input-inline" name="order" value="<?php echo "{$assignedOrder->email} (#{$assignedOrder->hostingId})" ?>" readonly>
                                <?php

                            }
                            else{
                                ?>

                                <script src="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/js/select2.full.min.js"></script>
                                <link rel="stylesheet" type="text/css" href="<?php echo $systemUrl ?>/modules/addons/rspanel/templates/css/select2.min.css">

                                <select class="form-control input-250" name="hostingId">
                                    <option value="">Please Select</option>
                                    <?php
                                        foreach ($unAssignedOrders as $rsOrder){

                                            $selected = '';
                                            if($rsOrder->hostingId == $vars['sid']){
                                                $selected = 'selected';
                                            }
                                            echo "<option value='{$rsOrder->hostingId}' {$selected}>{$rsOrder->email} (#{$rsOrder->hostingId})</option>";
                                        }
                                    ?>
                                </select>
                                <script>
                                    jQuery(document).ready(function(){
                                        jQuery('select[name="hostingId"]').select2();
                                    })
                                </script>
                                <?php
                            }
                            ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="btn-container">
                <?php if($isAssigned == true){
                        ?>
                        <input type="button" onclick="unAssignServer(<?php echo $assignedOrder->rsServerId ?>)";  value="Unassign Server" class="btn btn-primary">
                        <?php
                    }
                    else{
                    ?>
                        <input type="submit" id="btnAssignServer" value="<?php echo $LANG['assignServer.Label']; ?>" class="btn btn-primary">
                    <?php
                    }
                    ?>

                </div>
            </form>
            <!-- Confirm Box -->
            <div class="modal fade" id="unassignConfirmModal" tabindex="-1" role="dialog" aria-labelledby="unassignConfirmModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content panel panel-primary">
                        <div class="modal-header panel-heading">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                            <h4 class="modal-title" id="unassignConfirmLabel">Are you sure?</h4>
                        </div>
                        <div class="modal-body panel-body">
                            Are you sure you want to un-assign server?
                        </div>
                        <div class="modal-footer panel-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="btnUnassignServer" data-hostingid="0">OK</button>
                        </div>
                    </div>
                </div>
            </div>
            <script type="text/javascript">
                jQuery(document).ready(function(){
                    jQuery("form#rsAssinServer").submit(function(e){
                        e.preventDefault();

                        var btn = jQuery("form#rsAssinServer input#btnAssignServer");

                        btn.attr('disabled',true);
                        var oldBtnHtml = btn.val();

                        btn.val('Assigning...');

                        var url = jQuery(this).attr('action');
                        var data = jQuery(this).serialize();

                        $.ajax({
                            url : url,
                            method : "post",
                            data : data
                        }).done(function (result) {
                            if(result.success == 1){

                                swal({
                                        title: "Success",
                                        text: "Server assigned successfully!",
                                        type: "success"
                                    },
                                    function(){
                                        location.reload();
                                    }
                                );

                            }
                            else{
                                swal(
                                    'Error',
                                    result.errors.join("\n"),
                                    'error'
                                );
                            }

                            btn.val(oldBtnHtml);
                            btn.attr('disabled',false);

                        });
                    });

                    jQuery("button#btnUnassignServer").click(function(e){

                        url = "<?php echo $modulelink ?>&action=unassignserver";
                        var btn = jQuery(this);

                        btn.attr('disabled',true);
                        var oldBtnHtml = btn.val();

                        btn.val('UnAssigning...');

                        var rsid = btn.attr('data-serverid');

                        $.ajax({
                            url : url,
                            method : "post",
                            data : {rsid : rsid}
                        }).done(function (result) {
                            if(result.success == 1){

                                swal({
                                        title: "Success",
                                        text: "Server un-assigned successfully!",
                                        type: "success"
                                    },
                                    function(){
                                        location.reload();
                                    }
                                );

                            }
                            else{
                                swal(
                                    'Error',
                                    result.errors.join("\n"),
                                    'error'
                                );
                            }

                            btn.val(oldBtnHtml);
                            btn.attr('disabled',false);

                            $('#unassignConfirmModal').modal('hide');

                        });
                    });
                });

                function unAssignServer(rsServerId){

                    jQuery("button#btnUnassignServer").attr('data-serverid', rsServerId);
                    jQuery('#unassignConfirmModal').modal('show');
                }
            </script>
            <h2>Server Information</h2>
            <table class="form" width="100%">
                <tbody>
                    <tr>
                        <td class="fieldlabel">Server Name</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['serverLabel'] ?>
                        </td>
                        <td class="fieldlabel">Data Center</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['dataCenterLabel']; ?>
                        </td>
                    </tr>

                    <tr>
                    <td class="fieldlabel">Processor</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['cpuName']; ?>
                        </td>
                        <td class="fieldlabel">Memory</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['memorySize'].' '.$serverDetail['memoryType']  ?>
                        </td>


                    </tr>

                    <tr>
                        <td class="fieldlabel">Operating System</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['operatingSystem'] ?> <a class="btn btn-primary btn-sm" href="<?php echo $modulelink; ?>&action=manageos&rsid=<?php echo $rsServerId ?>">Re-Install</a>
                        </td>
                        <td class="fieldlabel">Status</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['status'] ?>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2>Storage</h2>
            <table class="form" width="100%">
            <tr>

                <td class="fieldlabel">Drive 1</td>
                <td class="fieldarea">
                    <?php echo $serverDetail['hardDrive1']; ?>
                </td>
                <td class="fieldlabel">Drive 2</td>
                    <td class="fieldarea">
                        <?php echo $serverDetail['hardDrive2']  ?>
                    </td>
                </tr>
                <tr>

                    <td class="fieldlabel">Drive 3</td>
                    <td class="fieldarea">
                        <?php echo $serverDetail['hardDrive3']; ?>
                    </td>
                    <td class="fieldlabel">Drive 4</td>
                    <td class="fieldarea">
                        <?php echo $serverDetail['hardDrive4'];  ?>
                    </td>
                </tr>
                <tr>
                    <td class="fieldlabel">RAID</td>
                    <td class="fieldarea">
                        <?php echo $serverDetail['raidName'] ?>
                    </td>
                    <td class="fieldlabel">Primary NIC</td>
                    <td class="fieldarea">
                        <?php echo $serverDetail['primaryNIC']; ?>
                    </td>
                </tr>
            </table>


            <h2>Bandwidth Usage Summary - Last 30 Days </h2>
            <table class="form" width="100%">
                <tbody>
                    <tr>
                    <td class="fieldlabel">Port Speed</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['portSpeed'] ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="fieldlabel">Bandwidth Used</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['bandwidthUsed'] ?> GB
                        </td>

                    </tr>
                    <tr>
                        <td class="fieldlabel">Full Speed Bandwidth</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['bandwidthAllowed'] ?> GB
                        </td>

                    </tr>
                </tbody>
            </table>

            <h2>Login Credentials</h2>
            <table class="form" width="100%">
                <tbody>
                    <tr>
                        <td class="fieldlabel">Username</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['username'] ?>
                        </td>

                    </tr>
                    <tr>

                        <td class="fieldlabel">Password</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['password']; ?>
                        </td>

                    </tr>
                </tbody>
            </table>
            <?php
            if(count($ipAddressList) > 0){

                ?>
                <h2>Server IP Assignment</h2>
                <table class="form" width="100%">
                    <tbody>
                        <?php
                        if($serverDetail['serverMac']){
                            ?>
                            <tr>
                                <td class="fieldlabel">Server MAC</td>
                                <td class="fieldarea">
                                    <?php echo $serverDetail['serverMac'] ?>
                                </td>

                            </tr>
                            <?php
                        }
                        ?>
                        <tr>
                            <td class="fieldlabel">IP Address</td>
                            <td class="fieldarea">
                                <select class="form-control select-inline" name="serverIP" id="serverIP" onchange="setIPAddressData(this)">
                                    <?php
                                    foreach($ipAddressList as $item){
                                        echo '<option value="'.$item['ipDescription'].'" data-custommac="'.$item['customMac'].'" data-ipaddressid="'.$item['ipAddressId'].'">'.$item['ipDescription'].'</option>';
                                    }
                                    ?>
                                </select>
                                <a id="btnReverseDNS" class="btn btn-primary btn-sm" href="">Reverse DNS</a>
                                <a id="btnDDoSProfile" class="btn btn-primary btn-sm" href="<?php echo $modulelink.'&action=ddosprofile&rsid='.$rsServerId; ?>">DDoS Profile</a>
                            </td>

                        </tr>

                        <?php
                        if($serverDetail['serverMac']){
                            ?>
                            <tr>
                                <td class="fieldlabel">MAC Address</td>
                                <td class="fieldarea">
                                    <input type="radio" name="macAddrType" id="macAddrTypeServer" value="server"> <label for="macAddrTypeServer">Use Server</label>
                                    <input type="radio" name="macAddrType" id="macAddrTypeCustom" value="custom"> <label for="macAddrTypeCustom">Use Custom</label>
                                </td>
                            </tr>
                            <tr id="customMACBox">
                                <td class="fieldlabel">Custom MAC</td>
                                <td class="fieldarea">
                                    <input type="text" class="form-control" name="customMAC" id="customMAC">
                                </td>

                            </tr>

                            <tr>
                                <td class="fieldlabel"></td>
                                <td>
                                   <input type="button" class="btn btn-primary btn-sm" id="btnUpdateMAC" value="Update MAC">
                                </td>

                            </tr>
                        <?php
                        }
                        ?>
                        <tr>
                            <td colspan="2"><strong>Total IPs: <?php echo count($ipAddressList) ?></strong></td>
                        </tr>
                        <tr>
                            <td colspan="2">


                    <table class="table table-list dataTable no-footer">
                        <thead>
                        <tr>
                            <th class="text-center">#</th>
                            <th class="text-center">IP</th>
                            <th class="text-center">Gateway</th>
                            <th class="text-center">Subnet</th>
                            <th class="text-center">Custom MAC</th>
                        </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach($ipAddressList as $key=>$item){
                                ?>
                                <tr>
                                    <td class="text-center"><?php echo $key + 1 ?></td>
                                    <td class="text-center"><?php echo $item['ipDescription'] ?></td>
                                    <td class="text-center"><?php echo $item['ipGateway']; ?></td>
                                    <td class="text-center"><?php echo $item['ipSubnet'] ?></td>
                                    <td class="text-center"><?php echo $item['customMac'] ?></td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                            </td>
                        </tr>

                    </tbody>
                </table>

            <?php
            }
            ?>
            <div class="btn-container">
                <input id="btnPowerOn" type="button" class="btn btn-primary" value="Power On">
                <input id="btnPowerOff" type="button" class="btn btn-primary" value="Power Off">
            </div>
            <script type="text/javascript">
                jQuery(document).ready(function(){

                    jQuery("input#btnPowerOn").click(function(e){
                        if (confirm("Are you sure you want to Power On the server? This may cause data loss or corruption.") == true) {
                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Processing...');

                            var url =  "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=dopoweron' ?>";

                            $.ajax({
                                url : url,
                                method : "post"
                            }).done(function (result) {

                                if(result.success == 1){
                                    alert("Power on successfully!");
                                }
                                else if(result.errors){
                                    alert(result.errors.join("\n"));
                                }
                                else{
                                    alert("Something went wrong");
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        }
                    });

                    jQuery("input#btnPowerOff").click(function(e){
                        if (confirm("Are you sure you want to Power Off the server? This may cause data loss or corruption.") == true) {
                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Processing...');

                            var url =  "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=dopoweroff' ?>";

                            $.ajax({
                                url : url,
                                method : "post"
                            }).done(function (result) {

                                if(result.success == 1){
                                    alert("Power Off successfully!");
                                }
                                else if(result.errors){
                                    alert(result.errors.join("\n"));
                                }
                                else{
                                    alert("Something went wrong");
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        }
                    });

                    jQuery("input#btnUpdateMAC").click(function(e){
                        if (confirm("Are you sure you want to update MAC.") == true) {
                            var btn = jQuery(this);

                            btn.attr('disabled',true);
                            btn.val('Updating...');

                            var url =  "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=setmacaddress' ?>";

                            var ip = $("select#serverIP").val();
                            var macAddrType = $("input[name='macAddrType']:checked").val();
                            var customMAC = $("input#customMAC").val();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : {ip : ip, macAddrType : macAddrType, customMAC: customMAC}
                                }).done(function (result) {
                                    if(result.success == 1){
                                        alert("MAC address updated successfully!");
                                    }
                                    else if(result.errors){
                                        alert(result.errors[0]);
                                    }
                                    else{
                                        alert("Something went wrong");
                                    }
                                    location.reload();
                            })

                        }
                    });

                    jQuery("input[name='macAddrType']").change(function(e){
                        if($(this).val() == 'custom'){
                            $("#customMACBox").show();
                        }
                        else{
                            $("#customMACBox").hide();
                        }
                    });

                    /*Trigger change on page load*/
                    $("select#serverIP").change();
                });

                function setIPAddressData(e){
                    /*set reverse dns url id*/
                    var ipAddressId  = $(e).find(":selected").attr('data-ipaddressid');
                    var reverseDNSUrl =  "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=reversedns&ipid=' ?>"+ipAddressId;
                    $("a#btnReverseDNS").attr('href', reverseDNSUrl);

                    var customMAC  = $(e).find(":selected").attr('data-custommac');
                    $("input#customMAC").val(customMAC);
                    if(customMAC == ''){
                        $("input#macAddrTypeServer").attr("checked", true).change();
                    }
                    else{
                        $("input#macAddrTypeCustom").attr("checked", true).change();
                    }
                }
            </script>

            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function manageos($vars){
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : 0;
            $isInstalling = false;
            $installationStatus = '';
            $serverDetail = [];
            $ipAddressList = [];
            $compitableOS = [];



            $apiObj = rs_getAPIObj();
            //get server details
            $getServerResp = $apiObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){
                $serverDetail = $getServerResp['data']['server'];
                $ipAddressList = $getServerResp['data']['ipAddressList'];
            }
            else{
                $errors = $getServerResp['errors'];
            }

            //get CDR Range
            $ipAddressData = [];
            foreach($ipAddressList as $ipData){

                $ipAddress = $ipData['ipDescription'];
                $gateway = $ipData['ipGateway'];

                $ips = CidrToIpRange($ipAddress, $gateway);

                $ipAddressData[$ipAddress] = [
                    'gateway' => $gateway,
                    'subnet' => $ipData['ipSubnet'],
                    'ips' => $ips

                ];

            }

            $ipAddressDataJson = json_encode($ipAddressData);

            //check installation status
            $installStatusResp = $apiObj->GetOSInstallStatus($rsServerId);

            if($installStatusResp['success'] == true){
                $isInstalling = true;
                $installationStatus = $installStatusResp['data'];
            }

            if(!$isInstalling){
                //get OS list
                $getOSResp = $apiObj->GetCompatibleOS($rsServerId);

                if($getOSResp['success'] == true){
                    $compitableOS = $getOSResp['data'];
                }
                else{
                    $errors = $getOSResp['errors'];
                }
            }

            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'manageos'); ?>
            <h2>Install/Re-Install Operating System</h2>

            <?php
            $orderedOS = rs_getOrderedOS($rsServerId);
            if (!empty($orderedOS)) {
                echo '<div class="alert alert-info">Customer ordered: <strong>' . htmlspecialchars($orderedOS) . '</strong></div>';
            }

            if(!empty($errors)){
                 foreach($errors as $error){
                     ?>
                     <div class="alert alert-danger"><?php echo $error; ?></div>
                     <?php
                 }
            }
            else{
                if($isInstalling == true){
                    ?>
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel" width="15%">Server Name</td>
                                <td class="fieldarea">
                                    <?php echo $serverDetail['serverLabel'] ?>
                                </td>

                            </tr>

                            <tr>
                                <td class="fieldlabel" width="15%">Status</td>
                                <td class="fieldarea">
                                    <?php echo $installationStatus; ?>
                                </td>
                            </tr>

                        </tbody>
                    </table>
                    <div class="btn-container">
                        <input type="button" id="btnCancelInstall" class="btn btn-danger" value="Cancel Install">
                        <a href="" class="btn btn-primary">
                            Refresh Status
                        </a>
                    </div>
                    <script type="text/javascript">
                        jQuery(document).ready(function(){

                            jQuery("input#btnCancelInstall").click(function(e){

                                var btn = jQuery(this);

                                btn.attr('disabled',true);
                                btn.val('Cancelling...');

                                var url = "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=cancelinstallos' ?>";

                                $.ajax({
                                    url : url,
                                    method : "post"
                                }).done(function (result) {
                                    if(result.success == 1){
                                        alert("Installation process cancelled successfully!");
                                    }
                                    else if(result.errors){
                                        alert(result.errors[0]);
                                    }
                                    else{
                                        alert("Something went wrong");
                                    }
                                    location.reload();

                                });
                            });
                        });
                    </script>

                    <?php

                }
                else{
                    ?>
                    <form id="frmInstallOS" method="post" action="<?php echo $modulelink.'&action=installos&rsid='.$rsServerId; ?>">
                        <div class="alert alert-warning">This process will wipe all of the data on this server.</div>
                        <div id="rsError"></div>
                        <table class="form" width="100%">
                            <tbody>
                                <tr>
                                    <td class="fieldlabel" width="15%">Server Name</td>
                                    <td class="fieldarea">
                                        <?php echo $serverDetail['serverLabel'] ?>
                                    </td>

                                </tr>

                                <tr>
                                    <td class="fieldlabel" width="15%">IP Block</td>
                                    <td class="fieldarea">
                                        <select class="form-control select-inline" name="serverIPBlock" id="serverIPBlock">
                                            <?php
                                            foreach($ipAddressData as $key => $item){
                                                echo '<option value="'.$key.'">'.$key.'</option>';
                                            }
                                            ?>
                                        </select>
                                    </td>
                                </tr>

                                <tr>
                                    <td class="fieldlabel" width="15%">Gateway</td>
                                    <td class="fieldarea">
                                       <input type="text" class="form-control input-250" name="serverGateway" id="serverGateway" value="" readonly>
                                    </td>

                                </tr>

                                <tr>
                                    <td class="fieldlabel" width="15%">Netmask</td>
                                    <td class="fieldarea">
                                        <input type="text" class="form-control input-250" name="serverNetmask" id="serverNetmask" value="" readonly>
                                    </td>

                                </tr>

                                <tr>
                                    <td class="fieldlabel" width="15%">Server IP</td>
                                    <td class="fieldarea">
                                         <select class="form-control select-inline" name="serverIP" id="serverIP">
                                             <?php
                                            foreach($ipAddressData as $key => $item){
                                                foreach ($item['ips'] as $ip){
                                                    echo '<option style="display:none;" value="'.$ip.'" data-ipblock="'.$key.'">'.$ip.'</option>';
                                                }
                                            }
                                            ?>
                                        </select>
                                    </td>

                                </tr>

                                <tr>
                                    <td class="fieldlabel" width="15%">License Key (Optional)</td>
                                    <td class="fieldarea">
                                        <input type="text" class="form-control input-250" name="licenseKey" value="">
                                    </td>

                                </tr>
                                <tr>
                                    <td class="fieldlabel" width="15%">OS to Install</td>
                                    <td class="fieldarea">
                                        <select id="operatingSystemId" class="form-control select-inline" name="operatingSystemId">
                                            <option value="">--Please Select--</option>
                                            <?php
                                            foreach($compitableOS as $os){
                                                echo '<option value="'.$os['operatingSystemId'].'">'.$os['osLabel'].'</option>';
                                            }
                                            ?>
                                        </select>
                                    </td>

                                </tr>
                                <tr>
                                    <td class="fieldlabel" width="15%">Partitioning Scheme</td>
                                    <td class="fieldarea">
                                        <select id="partitioningSchemeId" class="form-control select-inline" name="partitioningSchemeId" disabled>
                                            <option value="">--Please Select--</option>
                                        </select>
                                    </td>

                                </tr>
                            </tbody>
                        </table>
                        <div class="btn-container">
                            <input id="btnInstallOS" type="submit" class="btn btn-primary" value="Install OS">
                        </div>
                    </form>
                    <script type="text/javascript">
                        var ipAddressData = <?php echo $ipAddressDataJson; ?>;
                        var modulelink = "<?php echo $modulelink ?>";
                        var rsid = "<?php echo $rsServerId ?>";

                        jQuery(document).ready(function(){

                            jQuery("select#serverIPBlock").change(function(){
                                var ipBlock = jQuery(this).val();

                                /*hide all serverIp*/
                                jQuery("select#serverIP option").hide();

                                /*Display IP based on IP block*/
                                jQuery("select#serverIP option[data-ipblock='"+ipBlock+"']").show();

                                /*fill up gateway*/
                                jQuery.each(ipAddressData, function(key, item) {
                                    if(key == ipBlock){
                                        jQuery("input#serverGateway").val(item.gateway);
                                        jQuery("input#serverNetmask").val(item.subnet);
                                    }
                                });

                            });

                            jQuery("form#frmInstallOS").submit(function(e){
                                e.preventDefault();
                                jQuery('#rsError').html('');
                                var btn = jQuery("form#frmInstallOS input#btnInstallOS");

                                btn.attr('disabled',true);
                                var oldBtnHtml = btn.val();

                                btn.val('Installing...');

                                var url = jQuery(this).attr('action');
                                var data = jQuery(this).serialize();

                                $.ajax({
                                    url : url,
                                    method : "post",
                                    data : data
                                }).done(function (result) {
                                    if(result.success == 1){

                                        alert("Installation process started successfully!");

                                        location.reload();

                                    }
                                    else if(result.errors){
                                        var err = '<div class="alert alert-danger"><ul><li>'
                                        err += result.errors.join("</li><li>");
                                        err += '</li></ul></div>';

                                        jQuery('#rsError').html(err);
                                    }
                                    else{
                                        alert("Something went wrong");
                                    }

                                    btn.val(oldBtnHtml);
                                    btn.attr('disabled',false);

                                });
                            });

                            /*get Partitioning Scheme*/
                            jQuery("select#operatingSystemId").change(function(){
                                var operatingSystemId = jQuery(this).val();
                                var dd = jQuery("select#partitioningSchemeId");

                                dd.html("<option value=''>--Please Select--</option>");
                                dd.attr('disabled', true);

                                if(operatingSystemId){

                                    dd.html("<option value=''>Fetching....</option>");
                                    dd.attr('disabled', true);

                                    var url = modulelink+"&rsid="+rsid+"&action=getpartitioningschemes";

                                    $.ajax({
                                        url : url,
                                        method : "post",
                                        data : {operatingSystemId : operatingSystemId}
                                    }).done(function (result) {
                                        if(result.success == 1){
                                            var options = '<option value="">--Please Select--</option>';
                                            jQuery(result.partitionSchemes).each(function(index, partitionScheme){
                                                console.log(partitionScheme.partitioningSchemeId);
                                                options += '<option value="'+partitionScheme.partitioningSchemeId+'">'+partitionScheme.title+'</option>';
                                            });

                                            dd.html(options);
                                            dd.attr('disabled', false);
                                        }
                                        else if(result.errors){

                                            alert(result.errors.join("\n"));
                                        }
                                        else{
                                            alert("Something went wrong");
                                        }

                                    });
                                }
                            });

                            /*Fired manually on page load*/
                            jQuery("select#serverIPBlock").change();

                        });
                    </script>

                    <?php
                }
                ?>




            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function managekvm($vars){
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];
            $yourIP = '';
            $rsServerId = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : 0;
            $kvmDetails = [];
            $IPMISessions = [];


                //get server details
                $apiObj = rs_getAPIObj();

                $getServerResp = $apiObj->getServerDetails($rsServerId);

                if($getServerResp['success'] == true){

                    $serverDetail = $getServerResp['data']['server'];


                    //get KVM Details

                    $getKVMResp = $apiObj->getKVMDetails($rsServerId);

                    if($getKVMResp['success'] == true){
                        $kvmDetails = $getKVMResp['data'];

                        $yourIP = (!empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : $_SERVER['REMOTE_HOST']);

                        //get IPMI Sessions
                        $getIPMISessionResp = $apiObj->GetIPMISessions($rsServerId);

                        if($getIPMISessionResp['success'] == true){
                            $IPMISessions = $getIPMISessionResp['data'];
                        }
                        else{
                        $errors = $getIPMISessionResp['errors'];
                        }

                    }
                    else{
                        $errors = $getKVMResp['errors'];
                    }
                }
                else{
                    $errors = $getServerResp['errors'];
                }


            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'managekvm'); ?>
            <h2>KVM Over IP</h2>
            <?php $instantKvmUrl = rs_instant_kvm_link('admin', $rsServerId); ?>
            <?php if ($instantKvmUrl): ?>
            <div class="alert alert-info">
                <strong>Instant KVM</strong>
                <p>Open a dedicated browser console. Console access includes power, keyboard and media controls.</p>
                <a class="btn btn-primary" target="_blank" rel="noopener noreferrer" href="<?php echo htmlspecialchars($instantKvmUrl, ENT_QUOTES, 'UTF-8'); ?>">Open Instant KVM</a>
            </div>
            <?php endif; ?>
            <h3>Legacy KVM / IPMI</h3>

            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               else{
            ?>
            <div class="alert alert-info">Use the KVM Over IP interface to control the power of the server (power on, power off, reset) and to access the server directly from within the console if the server is not remotely accessible over the network. For more advanced users the KVM interface can also be used to completely re-install the operating system on the server.</div>
            <table class="form" width="100%">
                <tbody>
                    <tr>
                        <td class="fieldlabel">Server Name</td>
                        <td class="fieldarea">
                            <?php echo $serverDetail['serverLabel']; ?>
                        </td>
                    </tr>

                    <tr>
                        <td class="fieldlabel">Your IP</td>
                        <td class="fieldarea">
                        <input type="text" class="form-control input-250" name="yourIP" value="<?php echo $yourIP ?>">
                        </td>
                    </tr>

                    <tr>
                        <td class="fieldlabel">IPMI Access</td>
                        <td class="fieldarea">
                            <?php
                            if($kvmDetails['accessEnabled'] == true){
                                ?>
                                Enabled <input id="btnDisableKVM" type="button" class="btn btn-primary btn-sm" value="Disable">
                                <?php
                            }
                            else{
                                ?>
                                Disabled <input id="btnEnableKVM" type="button" class="btn btn-primary btn-sm" value="Enable">
                                <?php
                            }
                            ?>
                        </td>
                    </tr>
                    <?php
                    if($kvmDetails['accessEnabled'] == true){
                    ?>
                        <tr>
                            <td class="fieldlabel">KVM IP</td>
                            <td class="fieldarea">
                                <?php
                                echo $kvmDetails['kvM_IP'];
                                if($kvmDetails['kvM_IP']){
                                    echo ' <a class="btn btn-primary btn-sm" href="https://'.$kvmDetails['kvM_IP'].'" target="_blank">Launch KVM</a>';
                                }
                                ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">KVM Username</td>
                            <td class="fieldarea">
                                <?php echo $kvmDetails['kvM_User'] ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">KVM Password</td>
                            <td class="fieldarea">
                                <?php echo $kvmDetails['kvM_Password'] ?>
                            </td>
                        </tr>
                    <?php
                    }
                    ?>
                </tbody>
            </table>

            <h2>IPMI Sessions</h2>
            <table class="datatable" width="100%">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Server Name</th>
                    <th>Proxy IP</th>
                    <th>Expires</th>
                </tr>
                </thead>
                <tbody>
                    <?php
                    if(count($IPMISessions) > 0){
                        foreach($IPMISessions as $key => $item){
                            ?>
                            <tr>
                                <td class="text-center"><?php echo $key + 1 ?></td>
                                <td class="text-center"><?php echo $item['serverName'] ?></td>
                                <td class="text-center"><?php echo $item['proxyIP'] ?></td>
                                <td class="text-center"><?php echo date("m/d/Y H:i:s a", strtotime($item['expirationDateTime'])) ?></td>
                            </tr>
                            <?php
                        }
                    }
                    else{
                        ?>
                        <tr>
                            <td colspan="4" class="text-center">No active IPMI Sessions</td>
                        </tr>
                        <?php
                    }
                    ?>
                </tbody>
            </table>

            <script type="text/javascript">
                jQuery(document).ready(function(){

                    jQuery("input#btnEnableKVM").click(function(e){

                        var btn = jQuery(this);

                        btn.attr('disabled',true);
                        btn.val('Enabling...');

                        var url = "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=enablekvm' ?>";
                        var remoteIP = jQuery("input[name='yourIP']").val();

                        $.ajax({
                            url : url,
                            method : "post",
                            data : {remoteIP : remoteIP}
                        }).done(function (result) {
                            if(result.success == 1){
                                alert("KVM enabled successfully!");
                            }
                            else if(result.errors){
                                alert(result.errors[0]);
                            }
                            else{
                                alert("Something went wrong");
                            }
                            location.reload();

                        });
                    });

                    jQuery("input#btnDisableKVM").click(function(e){

                        var btn = jQuery(this);

                        btn.attr('disabled',true);
                        btn.val('Disabling...');

                        var url = "<?php echo $modulelink.'&rsid='.$rsServerId.'&action=disablekvm' ?>";

                        $.ajax({
                            url : url,
                            method : "post"
                        }).done(function (result) {
                            if(result.success == 1){
                                alert("KVM disabled successfully!");
                            }
                            else if(result.errors){
                                alert(result.errors[0]);
                            }
                            else{
                                alert("Something went wrong");
                            }
                            location.reload();

                        });
                    });
                });
            </script>

            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function bwstats($vars){
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : 0;


            $period = (isset($_GET['period']) ? $_GET['period'] : 'hour');
            $timezone = (isset($_GET['tz']) ? $_GET['tz'] : '46');

            $pagelink = $modulelink.'&rsid='.$rsServerId.'&action=bwstats';

            $timezones = rsgetTimeZoneList();

            $timezoneOffset = 'UTC';
            if(isset($timezones[$timezone])){
                $timezoneOffset = $timezones[$timezone]['utc'];
            }

            $periods = ['hour' => 'Last Hour', 'day' => 'Last Day', 'month' => 'Last Month', 'year' => 'Last Year'];
            $periodDateFormats = [
               'hour' => 'H:i:s', 'day' => 'H:i:s', 'month' => 'Y-m-d', 'year' => 'Y-m-d'
            ];

            $chartTitle = '';
            $chartData = [];




            //get server details
            $apiObj = rs_getAPIObj();

            //get Bandwith Graph
            $getBandwidthResp = $apiObj->GetBandwidthGraph($rsServerId, $period, $timezoneOffset);

            if($getBandwidthResp['success'] == true){

                $chartTitle = $getBandwidthResp['data']['switchLabel'].' - '.$getBandwidthResp['data']['switchPortLabel'];
                $inSpeedTitle = "In SPeed ({$getBandwidthResp['data']['bandwidthSummary']['inSpeed']} MB)";
                $outSpeedTitle = "Out SPeed ({$getBandwidthResp['data']['bandwidthSummary']['outSpeed']} MB) ";
                $inTrafficTitle = "In Traffic ({$getBandwidthResp['data']['bandwidthSummary']['inTraffic']} MB)";
                $outTrafficTitle = "Out Traffic ({$getBandwidthResp['data']['bandwidthSummary']['outTraffic']} MB)";

                $chartData[] = ['Period', $inSpeedTitle, $outSpeedTitle, $inTrafficTitle, $outTrafficTitle];

                $bandWidthLogs = $getBandwidthResp['data']['bandwidthLogs'];

                foreach ($bandWidthLogs as $timeStr => $bandWidthLog){

                    if(count($bandWidthLog) == 4){
                        if(isset($periodDateFormats[$period])){
                            $timeStr = date($periodDateFormats[$period], strtotime($timeStr));
                        }
                        $chartData[] = [$timeStr, $bandWidthLog[0], $bandWidthLog[1], $bandWidthLog[2], $bandWidthLog[3]];
                    }
                }

            }
            else{
                $errors = $getBandwidthResp['errors'];
            }



            ?>
            <script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'bwstats'); ?>
            <h2>Server Bandwidth Stats</h2>
            <hr>
            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               else{
                $chartData = json_encode($chartData);
                ?>
                <div class="row text-center">
                    <div class="col-sm-1 mt-2">
                        <label>Period:</label>
                    </div>
                    <div class="col-sm-2">
                        <select class="form-control" id="statPeriod" name="statPeriod">
                            <?php
                                foreach($periods as $key => $label){
                                    $selected = ($key == $period ? 'selected="selected"' : '');
                                    echo '<option value="'.$key.'" '.$selected.'>'.$label.'</option>';
                                }
                            ?>

                        </select>
                    </div>
                    <div class="col-sm-1 mt-2">
                        <label>Timezone:</label>
                    </div>
                    <div class="col-sm-4">
                        <select class="form-control" id="statTimeZone" name="statTimeZone">
                            <?php
                            foreach($timezones as $key => $item){
                                $selected = ($key == $timezone ? 'selected="selected"' : '');
                                echo '<option value="'.$key.'" '.$selected.'>'.$item['timezone'].'</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <hr>
                <div id="bwstateChart" style="width: 100%; height: 500px;"></div>

                <script type="text/javascript">
                    google.charts.load('current', {'packages':['corechart']});
                    google.charts.setOnLoadCallback(drawChart);

                    function drawChart() {
                      var data = google.visualization.arrayToDataTable(<?php echo $chartData ?>);

                      var options = {
                        title: '<?php echo $chartTitle ?>',
                        legend: {position: 'top', maxLines: 3},
                        hAxis: {title: 'Period'},
                        vAxis: {title: 'Volume(MB)', minValue: 0}
                      };

                      var chart = new google.visualization.AreaChart(document.getElementById('bwstateChart'));
                      chart.draw(data, options);
                    }

                    jQuery(document).ready(function(){
                         jQuery("select#statPeriod, select#statTimeZone").change(function(){

                             var period = jQuery("select#statPeriod").val();
                             var timezone = jQuery("select#statTimeZone").val();
                             var url = "<?php echo $pagelink; ?>";
                             url += '&period=' + period + '&tz='+timezone;

                             document.location = url;
                         });
                    });

                </script>

                <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function backupstorage($vars){
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? $_REQUEST['rsid'] : 0;
            $backupStorage = [];


                //get server details
                $apiObj = rs_getAPIObj();
                //get KVM Details
                $getBackupStorageResp = $apiObj->GetCustomerBackupStorage($rsServerId);



                if($getBackupStorageResp['success'] == true){
                    if(!empty($getBackupStorageResp['data']) && isset($getBackupStorageResp['data'][0]['backupSpaceId'])){
                        $backupSpaceId = $getBackupStorageResp['data'][0]['backupSpaceId'];

                        /*Get backup storage details*/
                        $getBackupStorageDetailsResp = $apiObj->GetBackupStorageDetails($backupSpaceId);
                        if($getBackupStorageDetailsResp['success'] == true){

                            $backupStorage = $getBackupStorageDetailsResp['data'];

                        }
                        else{
                            $errors = $getBackupStorageDetailsResp['errors'];
                        }
                    }
                    else{
                        $errors[] = "No Backup storage found";
                    }

                }
                else{
                    $errors = $getBackupStorageResp['errors'];
                }



            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'backupstorage'); ?>
            <h2>Manage Backup Storage</h2>

            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               else{
            ?>
            <form id="frmbackupStorage" method="post" action="<?php echo $modulelink.'&action=updatebackupstorage&rsid='.$rsServerId ?>">

                <div id="rsError"></div>
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel" width="15%">Server Name</td>
                            <td class="fieldarea">
                                <?php echo $backupStorage['serverLabel'] ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">Backup Space Name</td>
                            <td class="fieldarea">
                                <?php echo $backupStorage['backupSpaceName'] ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">Total Size</td>
                            <td class="fieldarea">
                                <?php
                                echo $backupStorage['totalSize']
                                ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">Size Remaining</td>
                            <td class="fieldarea">
                                <?php
                                echo $backupStorage['sizeRemaining'];

                                ?>
                            </td>
                        </tr>
                        <?php
                        foreach($backupStorage['ftp'] as $ftp){
                            ?>
                            <tr>
                                <td class="text-center" colspan="2">
                                    <?php
                                    if($ftp['linkType'] == 'Private'){
                                        echo "<strong>Private Account</strong>";
                                    }
                                    else if($ftp['linkType'] == 'Public'){
                                        echo "<strong>Public Account</strong>";
                                    }
                                    ?>
                                </td>

                            </tr>
                            <tr>
                                <td class="fieldlabel">Name</td>
                                <td class="fieldarea">
                                    <?php echo $ftp['userName'] ?>
                                </td>
                            </tr>

                            <tr>
                                <td class="fieldlabel">FTP IP Address</td>
                                <td class="fieldarea">
                                    <?php
                                    if($ftp['linkType'] == 'Private'){
                                        echo $ftp['ftpPrivateIP'];
                                    }
                                    else if($ftp['linkType'] == 'Public'){
                                       echo $ftp['ftpPublicIP'];
                                    }
                                    ?>
                                </td>
                            </tr>

                            <tr>
                                <td class="fieldlabel">Password</td>
                                <td class="fieldarea">
                                    <input type="text" class="form-control input-250" name="ftpPassword[]" value="">
                                </td>

                            </tr>

                            <tr>
                                <td class="fieldlabel">Enable</td>
                                <td class="fieldarea">
                                    <select class="form-control select-inline" name="enable[]">
                                        <option value="true" <?php echo ($ftp['enabledSw'] == 'true' ? "selected" : ""); ?>>Yes</option>
                                        <option value="false" <?php echo ($ftp['enabledSw'] == 'false' ? "selected" : ""); ?>>No</option>
                                    </select>
                                    <input type="hidden" class="form-control" name="ftpAccountId[]" value="<?php echo $ftp['ftpAccountsId']; ?>">
                                </td>

                            </tr>
                            <?php
                        }
                        ?>

                    </tbody>
                </table>
                <div class="btn-container">
                    <input id="btnUpdateStorage" type="button" class="btn btn-primary" value="Update">
                </div>
            </form>
            <script type="text/javascript">

                var modulelink = "<?php echo $modulelink; ?>";


                    jQuery(document).ready(function(){

                        jQuery("input#btnUpdateStorage").click(function(e){

                            jQuery('#rsError').html('');
                            var btn = jQuery(this);
                            var frm = jQuery("form#frmbackupStorage");

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Updating...');


                            var url = frm.attr('action');
                            var data = frm.serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){

                                    alert("Updated successfully!");

                                    location.reload();

                                }
                                else if(result.errors){
                                    var err = '<ul class="alert alert-danger"><li>'
                                    err += result.errors.join("</li><li>");
                                    err += '</li></ul>';

                                    jQuery('#rsError').html(err);
                                }
                                else{
                                    alert("Something went wrong");
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });
                    });
                </script>

            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function reversedns($vars){
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? (int)$_REQUEST['rsid'] : 0;
            $requestedIpAddressId = isset($_GET['ipid']) ? (int)$_GET['ipid'] : 0;
            $ipAddressId = 0;
            $serverDetail = [];
            $ipAddressList = [];
            $rDNSIPs = [];

            $apiObj = rs_getAPIObj();

            //get server details
            $getServerResp = $apiObj->getServerDetails($rsServerId);

            if($getServerResp['success'] == true){
                $serverDetail = $getServerResp['data']['server'];
                $ipAddressList = $getServerResp['data']['ipAddressList'];

                if(empty($ipAddressList)){
                    $errors[] = "No IP addresses are assigned to this server.";
                }
                else{
                    //if a specific ipid was requested, verify it belongs to this server
                    if($requestedIpAddressId > 0){
                        foreach($ipAddressList as $ipData){
                            if((int)$ipData['ipAddressId'] === $requestedIpAddressId){
                                $ipAddressId = $requestedIpAddressId;
                                break;
                            }
                        }
                        if($ipAddressId === 0){
                            $errors[] = "The requested IP block is not assigned to this server.";
                        }
                    }
                    else{
                        //no ipid in URL — default to the first IP block on the server
                        $ipAddressId = (int)$ipAddressList[0]['ipAddressId'];
                    }

                    if($ipAddressId > 0){
                        //get rDNS IP List (falls back to local CIDR expansion when the
                        //API returns no IPs for this block, e.g. single-IP /32 blocks)
                        $rDNSIPs = rs_getBlockIps($apiObj, $ipAddressId, $ipAddressList);
                        if(empty($rDNSIPs)){
                            $errors[] = "No IP addresses are available for reverse DNS on this IP block.";
                        }
                    }
                }
            }
            else{
                $errors = $getServerResp['errors'];
            }



            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'reversedns'); ?>
            <h2>Reverse DNS</h2>

            <?php
               if(!empty($errors)){
                    foreach($errors as $error){
                        ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php
                    }
               }
               if(!empty($ipAddressList)){
            ?>
            <div id="rsError"></div>
            <form id="frmrDNS" method="post" action="<?php echo $modulelink ?>&action=setreversedns&rsid=<?php echo $rsServerId ?>&ipid=<?php echo $ipAddressId ?>">
                <table class="form" width="100%">
                    <tbody>
                        <tr>
                            <td class="fieldlabel">Server Name</td>
                            <td class="fieldarea">
                                <?php echo $serverDetail['serverLabel']; ?>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">IP Block</td>
                            <td class="fieldarea">
                                <select class="form-control select-inline" name="ipBlock" id="ipBlock">
                                <?php
                                foreach($ipAddressList as $ipData){
                                    $blockId = (int)$ipData['ipAddressId'];
                                    $blockLabel = isset($ipData['ipDescription']) ? $ipData['ipDescription'] : $blockId;
                                    $selected = ($blockId === $ipAddressId) ? ' selected' : '';
                                    echo '<option value="'.$blockId.'"'.$selected.'>'.htmlspecialchars($blockLabel).'</option>';
                                }
                                ?>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">IP Address</td>
                            <td class="fieldarea">
                                <select class="form-control select-inline" name="ipAddress" id="ipAddress"<?php echo empty($rDNSIPs) ? ' disabled' : ''; ?>>
                                <?php
                                if(empty($rDNSIPs)){
                                    echo '<option value="">No IPs available</option>';
                                }
                                foreach($rDNSIPs as $key => $item){
                                    echo '<option value="'.htmlspecialchars($item).'">'.htmlspecialchars($item).'</option>';
                                }
                                ?>
                            </select>
                            </td>
                        </tr>

                        <tr>
                            <td class="fieldlabel">Reverse DNS Record</td>
                            <td class="fieldarea">
                                <input type="text" class="form-control input-250" name="rDNSRecord" value="">
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="btn-container">
                    <input type="hidden" name="ipAddressId" value="<?php echo $ipAddressId ?>">
                    <input id="btnSaveReverseDNS" type="submit" class="btn btn-primary" value="Update"<?php echo empty($rDNSIPs) ? ' disabled' : ''; ?>>
                </div>
            </form>
            <script type="text/javascript">
                jQuery(document).ready(function(){
                    var modulelink = "<?php echo $modulelink ?>";
                    var rsid = "<?php echo $rsServerId; ?>";
                    var ipAddressId = "<?php echo $ipAddressId; ?>";

                    jQuery("select#ipBlock").change(function(){
                        var newIpId = jQuery(this).val();
                        if(newIpId && newIpId != ipAddressId){
                            window.location.href = modulelink + "&action=reversedns&rsid=" + rsid + "&ipid=" + newIpId;
                        }
                    });

                    jQuery("select#ipAddress").change(function(){

                            var dd = $(this);
                            var ipAddress = dd.val();

                            $('#rsError').html('');
                            $("form#frmrDNS input[name='rDNSRecord']").val('');

                            if(!ipAddress){
                                return;
                            }

                            dd.attr('disabled',true);

                            var url = modulelink+"&action=getreversedns&rsid="+rsid;
                            var data = {ipAddressId : ipAddressId, ipAddress: ipAddress}

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){
                                    $("form#frmrDNS input[name='rDNSRecord']").val(result.dnsRecord);
                                }
                                else if(result.errors){
                                    var err = '<div class="alert alert-danger"><ul><li>'
                                    err += result.errors.join("</li><li>");
                                    err += '</li></ul></div>'

                                    $('#rsError').html(err);
                                }
                                else{
                                    alert("Something went wrong");
                                }

                                dd.attr('disabled',false);

                            });

                    });

                    jQuery("form#frmrDNS").submit(function(e){
                            e.preventDefault();
                            $('#rsError').html('');

                            var btn = jQuery("form#frmrDNS input#btnSaveReverseDNS");

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Updating...');

                            var url = jQuery(this).attr('action');
                            var data = jQuery(this).serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){
                                    alert("Record updated successfully!");
                                }
                                else if(result.errors){
                                    var err = '<div class="alert alert-danger"><ul><li>'
                                    err += result.errors.join("</li><li>");
                                    err += '</li></ul></div>'

                                    $('#rsError').html(err);
                                }
                                else{
                                    alert("Something went wrong");
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });



                        /*Fired manually on page load*/
                        jQuery("select#ipAddress").change();
                });
            </script>

            <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    function ddosprofile($vars){
        try{
            $modulelink = $vars['modulelink'];
            $errors = [];

            $rsServerId = isset($_REQUEST['rsid']) ? (int)$_REQUEST['rsid'] : 0;
            $serverDetail = [];
            $ipAddressList = [];
            $profiles = [];
            $allowFlowspec = true;

            $apiObj = rs_getAPIObj();

            $getServerResp = $apiObj->getServerDetails($rsServerId);
            if($getServerResp['success'] == true){
                $serverDetail = $getServerResp['data']['server'];
                $ipAddressList = $getServerResp['data']['ipAddressList'];
            }
            else{
                $errors = $getServerResp['errors'];
            }

            $featureUnavailable = false;
            if(empty($errors)){
                $profilesResp = $apiObj->getDDoSProfiles();
                if($profilesResp['success'] == true){
                    $data = $profilesResp['data'];
                    if(isset($data['profiles']) && is_array($data['profiles'])){
                        $profiles = $data['profiles'];
                    }
                    elseif(is_array($data)){
                        $profiles = $data;
                    }
                }
                else{
                    $allowFlowspec = false;
                    $httpCode = isset($profilesResp['httpCode']) ? (int)$profilesResp['httpCode'] : 0;
                    //DDoS Profiles requires AllowFlowspecProfiles = true on the account.
                    //A 403 (or any non-transient rejection) means the account does not have the feature.
                    if($httpCode === 0){
                        //transient network/timeout error — not a feature conclusion
                        $errors = $profilesResp['errors'];
                    }
                    elseif($httpCode === 401){
                        $errors[] = "Could not authenticate with the ReliableSite API. Please check the API key in the module settings.";
                    }
                    else{
                        $featureUnavailable = true;
                        $errors[] = "DDoS Profiles are not enabled on this ReliableSite account. Please contact ReliableSite to request access to FlowSpec profiles.";
                    }
                }
            }

            //pull profiles into a flat shape and filter assigned IPs to this server
            $serverProfiles = [];
            foreach($profiles as $profile){
                $inner = isset($profile['profile']) && is_array($profile['profile']) ? $profile['profile'] : $profile;
                $assignedIps = isset($profile['ips']) && is_array($profile['ips']) ? $profile['ips'] : [];

                $serverAssigned = [];
                foreach($assignedIps as $ipEntry){
                    $ipStr = isset($ipEntry['ipAddress']) ? $ipEntry['ipAddress'] : (isset($ipEntry['ip']) ? $ipEntry['ip'] : '');
                    if(rs_ipBelongsToServer($ipStr, $ipAddressList)){
                        $serverAssigned[] = [
                            'ipId' => isset($ipEntry['ipId']) ? $ipEntry['ipId'] : (isset($ipEntry['id']) ? $ipEntry['id'] : ''),
                            'ip' => $ipStr,
                        ];
                    }
                }

                $serverProfiles[] = [
                    'profileId' => isset($inner['id']) ? $inner['id'] : '',
                    'dataSourceId' => isset($profile['dataSourceId']) ? $profile['dataSourceId'] : '',
                    'name' => isset($inner['name']) ? $inner['name'] : 'Profile',
                    'dataCenterName' => isset($profile['dataCenterName']) ? $profile['dataCenterName'] : '',
                    'assignedIps' => $serverAssigned,
                ];
            }

            //the assign dropdown is driven by THIS server's own IP blocks (the tab is server-scoped).
            //myAvailableIps is only used to look up each block's datacenter for profile filtering.
            $myAvailableIps = isset($data['myAvailableIps']) && is_array($data['myAvailableIps']) ? $data['myAvailableIps'] : [];
            $assignableBlocks = [];
            foreach($ipAddressList as $ipData){
                $ipStr = isset($ipData['ipDescription']) ? trim($ipData['ipDescription']) : '';
                if($ipStr === ''){
                    continue;
                }
                //resolve this block's datacenter from the account's available-IP list, if known
                $dataCenterName = '';
                foreach($myAvailableIps as $entry){
                    $availIp = isset($entry['ipAddress']) ? trim($entry['ipAddress']) : '';
                    if($availIp !== '' && rs_cidrInCidr($availIp, $ipStr)){
                        $dataCenterName = isset($entry['dataCenterName']) ? $entry['dataCenterName'] : '';
                        break;
                    }
                }
                $assignableBlocks[] = [
                    'value' => $ipStr,
                    'isCidr' => (strpos($ipStr, '/') !== false),
                    'ipAddressId' => (int)$ipData['ipAddressId'],
                    'dataCenterName' => $dataCenterName,
                ];
            }

            ?>
            <?php echo rs_adminNavTabs($modulelink, 'servers'); ?>
            <?php echo rs_adminServerNavTabs($modulelink, $rsServerId, 'ddosprofile'); ?>
            <h2>DDoS Profile</h2>

            <?php
            if($featureUnavailable){
                echo '<div class="alert alert-info">'.htmlspecialchars($errors[0]).'</div>';
            }
            elseif(!empty($errors)){
                foreach($errors as $error){
                    echo '<div class="alert alert-danger">'.htmlspecialchars($error).'</div>';
                }
            }

            if($allowFlowspec && !empty($serverDetail)){
            ?>
            <div id="rsError"></div>
            <table class="form" width="100%">
                <tbody>
                    <tr>
                        <td class="fieldlabel">Server Name</td>
                        <td class="fieldarea"><?php echo htmlspecialchars($serverDetail['serverLabel']); ?></td>
                    </tr>
                </tbody>
            </table>

            <h3>Assign IP to Profile</h3>
            <?php if(empty($serverProfiles)){ ?>
                <div class="alert alert-info">No FlowSpec profiles are available on this account.</div>
            <?php } elseif(empty($assignableBlocks)){ ?>
                <div class="alert alert-info">This server has no IP addresses.</div>
            <?php } else { ?>
                <form id="frmAssignDDoS" method="post" action="<?php echo $modulelink ?>&action=assignddosip&rsid=<?php echo $rsServerId ?>">
                    <table class="form" width="100%">
                        <tbody>
                            <tr>
                                <td class="fieldlabel">Subnet / IP</td>
                                <td class="fieldarea">
                                    <select class="form-control select-inline" name="block" id="ddosBlock">
                                        <?php foreach($assignableBlocks as $b){
                                            $dc = isset($b['dataCenterName']) ? $b['dataCenterName'] : '';
                                            echo '<option value="'.htmlspecialchars($b['value']).'" data-iscidr="'.($b['isCidr'] ? '1' : '0').'" data-ipaddressid="'.(int)$b['ipAddressId'].'" data-datacenter="'.htmlspecialchars($dc).'">'.htmlspecialchars($b['value']).'</option>';
                                        } ?>
                                    </select>
                                    <span class="help-block">Only subnets/IPs on this server are shown.</span>
                                </td>
                            </tr>
                            <tr>
                                <td class="fieldlabel">Profile</td>
                                <td class="fieldarea">
                                    <select class="form-control select-inline" name="profile" id="ddosProfile"></select>
                                    <span class="help-block" id="ddosProfileNote"></span>
                                </td>
                            </tr>
                            <tr id="ddosScopeRow">
                                <td class="fieldlabel">Scope</td>
                                <td class="fieldarea">
                                    <label style="margin-right:14px;"><input type="radio" name="scope" value="subnet" checked> Entire subnet</label>
                                    <label><input type="radio" name="scope" value="single"> Single IP within this subnet</label>
                                </td>
                            </tr>
                            <tr id="ddosSingleIpRow" style="display:none;">
                                <td class="fieldlabel">IP</td>
                                <td class="fieldarea">
                                    <select class="form-control select-inline" name="singleIp" id="ddosSingleIp"></select>
                                </td>
                            </tr>
                            <input type="hidden" name="ipInput" id="ddosIpInput" value="">
                        </tbody>
                    </table>
                    <div class="btn-container">
                        <input id="btnAssignDDoS" type="submit" class="btn btn-primary" value="Assign">
                    </div>
                </form>
            <?php } ?>

            <h3>Currently Assigned IPs on this Server</h3>
            <table class="table table-list dataTable no-footer">
                <thead>
                    <tr>
                        <th>Profile</th>
                        <th>IP</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $rows = 0;
                    foreach($serverProfiles as $p){
                        foreach($p['assignedIps'] as $entry){
                            $rows++;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($p['name']); ?></td>
                                <td><?php echo htmlspecialchars($entry['ip']); ?></td>
                                <td class="text-center">
                                    <form method="post" action="<?php echo $modulelink ?>&action=removeddosip&rsid=<?php echo $rsServerId ?>" class="frmRemoveDDoS" style="display:inline;">
                                        <input type="hidden" name="dataSourceId" value="<?php echo (int)$p['dataSourceId']; ?>">
                                        <input type="hidden" name="profileId" value="<?php echo (int)$p['profileId']; ?>">
                                        <input type="hidden" name="ipId" value="<?php echo htmlspecialchars($entry['ipId']); ?>">
                                        <input type="hidden" name="ipAddress" value="<?php echo htmlspecialchars($entry['ip']); ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                            <?php
                        }
                    }
                    if($rows === 0){
                        echo '<tr><td colspan="3" class="text-center">No DDoS profile assignments for this server.</td></tr>';
                    }
                    ?>
                </tbody>
            </table>

            <script type="text/javascript">
                jQuery(document).ready(function(){
                    var modulelink = "<?php echo $modulelink ?>";
                    var rsid = "<?php echo $rsServerId; ?>";
                    var rsProfiles = <?php echo json_encode(array_map(function($p){
                        return [
                            'value' => (int)$p['dataSourceId'].':'.(int)$p['profileId'],
                            'label' => $p['name'].($p['dataCenterName'] ? ' ('.$p['dataCenterName'].')' : ''),
                            'dc' => (string)$p['dataCenterName'],
                        ];
                    }, $serverProfiles)); ?>;

                    function filterProfiles(){
                        var dc = jQuery('#ddosBlock option:selected').attr('data-datacenter') || '';
                        var known = dc !== '' && dc.toLowerCase() !== 'unknown';
                        var $profile = jQuery('#ddosProfile');
                        var prev = $profile.val();
                        $profile.empty();
                        var shown = 0;
                        jQuery.each(rsProfiles, function(_, p){
                            if(known && p.dc !== dc){ return; }
                            $profile.append(jQuery('<option>').val(p.value).text(p.label));
                            shown++;
                        });
                        if(prev && $profile.find('option[value="' + prev + '"]').length){
                            $profile.val(prev);
                        }
                        if(shown === 0){
                            $profile.append(jQuery('<option>').val('').text('No profiles available for this location'));
                        }
                        jQuery('#ddosProfileNote').text(
                            known ? ('Showing profiles for ' + dc + '.') : 'Location unknown — showing all profiles.'
                        );
                    }

                    function postJson(form){
                        var $form = jQuery(form);
                        var $btn = $form.find('button[type=submit], input[type=submit]');
                        var oldVal = $btn.is('input') ? $btn.val() : $btn.text();
                        $btn.attr('disabled', true);
                        if($btn.is('input')) $btn.val('Working...'); else $btn.text('Working...');
                        jQuery('#rsError').html('');

                        jQuery.ajax({
                            url: $form.attr('action'),
                            method: 'post',
                            data: $form.serialize()
                        }).done(function(result){
                            if(result.success == 1){
                                window.location.reload();
                            }
                            else if(result.errors){
                                var err = '<div class="alert alert-danger"><ul><li>';
                                err += result.errors.join('</li><li>');
                                err += '</li></ul></div>';
                                jQuery('#rsError').html(err);
                                $btn.attr('disabled', false);
                                if($btn.is('input')) $btn.val(oldVal); else $btn.text(oldVal);
                            }
                            else{
                                alert('Something went wrong');
                                $btn.attr('disabled', false);
                                if($btn.is('input')) $btn.val(oldVal); else $btn.text(oldVal);
                            }
                        });
                    }

                    function refreshScopeUI(){
                        var $sel = jQuery('#ddosBlock option:selected');
                        var isCidr = $sel.attr('data-iscidr') === '1';
                        if(isCidr){
                            jQuery('#ddosScopeRow').show();
                        }
                        else{
                            jQuery('#ddosScopeRow').hide();
                            jQuery('input[name=scope][value=subnet]').prop('checked', true);
                        }
                        applyScope();
                    }

                    function applyScope(){
                        var scope = jQuery('input[name=scope]:checked').val() || 'subnet';
                        if(scope === 'single'){
                            jQuery('#ddosSingleIpRow').show();
                            loadSingleIps();
                        }
                        else{
                            jQuery('#ddosSingleIpRow').hide();
                        }
                    }

                    function loadSingleIps(){
                        var $sel = jQuery('#ddosBlock option:selected');
                        var ipAddressId = $sel.attr('data-ipaddressid');
                        var $target = jQuery('#ddosSingleIp');
                        $target.html('<option value="">Loading...</option>').prop('disabled', true);

                        jQuery.ajax({
                            url: modulelink + '&action=getblockips&rsid=' + rsid,
                            method: 'post',
                            data: { ipAddressId: ipAddressId }
                        }).done(function(result){
                            $target.empty();
                            if(result.success == 1 && result.ips && result.ips.length){
                                jQuery.each(result.ips, function(_, ip){
                                    $target.append('<option value="' + ip + '">' + ip + '</option>');
                                });
                                $target.prop('disabled', false);
                            }
                            else{
                                $target.append('<option value="">No IPs available</option>');
                            }
                        });
                    }

                    jQuery('#ddosBlock').change(function(){
                        refreshScopeUI();
                        filterProfiles();
                    });
                    jQuery('input[name=scope]').change(applyScope);
                    refreshScopeUI();
                    filterProfiles();

                    jQuery('#frmAssignDDoS').submit(function(e){
                        e.preventDefault();
                        var scope = jQuery('input[name=scope]:checked').val() || 'subnet';
                        var blockVal = jQuery('#ddosBlock').val();
                        var ipInput = (scope === 'single') ? jQuery('#ddosSingleIp').val() : blockVal;
                        if(!ipInput){
                            jQuery('#rsError').html('<div class="alert alert-danger">Please choose an IP.</div>');
                            return;
                        }
                        jQuery('#ddosIpInput').val(ipInput);
                        postJson(this);
                    });

                    jQuery('.frmRemoveDDoS').submit(function(e){
                        e.preventDefault();
                        if(!confirm('Remove this IP from the DDoS profile?')) return;
                        postJson(this);
                    });
                });
            </script>
            <?php
            }
        }
        catch (\Throwable $e){
            logActivity("ReliableSite: Error in DDoS Profile {$e->getMessage()} at {$e->getFile()}:{$e->getLine()}");
            echo '<div class="alert alert-danger">DDoS Profile page error: '.htmlspecialchars($e->getMessage()).' ('.htmlspecialchars(basename($e->getFile())).':'.(int)$e->getLine().')</div>';
        }
    }

    public function products($vars)
    {
        try{

            // Get common module parameters
            $modulelink = $vars['modulelink'];
            $LANG = $vars['_lang'];
            $errors = [];


            $importPackageGroup = rsGetSettings('import_package_group');
            $orderHostnameBase = rsGetSettings('order_hostname_base');
            if ($orderHostnameBase === '') { $orderHostnameBase = 'dedicados.linknacional.com'; }
            $importProfitMargin = rsGetSettings('import_profit_margin');
            $importMarginType = rsGetSettings('import_margin_type');
            if ($importMarginType !== 'fixed') {
                $importMarginType = 'percentage';
            }

            // Separate margin for config options (IPs, DDoS profiles, rDNS, etc.).
            // Mode 'custom' uses its own value/type; anything else inherits the server margin.
            $importConfigMarginMode = rsGetSettings('import_config_margin_mode') === 'custom' ? 'custom' : 'inherit';
            $importConfigProfitMargin = rsGetSettings('import_config_profit_margin');
            $importConfigMarginType = rsGetSettings('import_config_margin_type');
            if ($importConfigMarginType !== 'fixed') {
                $importConfigMarginType = 'percentage';
            }

            $importCurrencyCode = rsGetSettings('import_currency_code');

            $importCurrencyCode = explode(',', $importCurrencyCode);

            $importConfigStyle = rsGetSettings('import_config_style');
            $importEnableCronEmail = rsGetSettings('import_enable_cron_email');
            $importSyncAdminId = (int) rsGetSettings('import_sync_admin_id');
            $excludedProducts = rsGetSettings('import_excluded_products');
            $orderDefaultPaymentMethod = rsGetSettings('order_default_payment_method');
            $importSetupFeeDefault = rsGetSettings('import_setup_fee_default');
            $importSetupFeeOverrides = json_decode((string) rsGetSettings('import_setup_fee_overrides'), true);
            if (!is_array($importSetupFeeOverrides)) {
                $importSetupFeeOverrides = [];
            }

            // Live Order API payment methods for the default-gateway dropdown (best effort).
            $orderPaymentMethods = [];
            try{
                $orderApi = rs_getOrderAPIObj();
                if(empty($orderApi->getErrors())){
                    $pmResp = $orderApi->getPaymentMethods();
                    if(!empty($pmResp['success']) && isset($pmResp['data']['paymentMethods']) && is_array($pmResp['data']['paymentMethods'])){
                        foreach($pmResp['data']['paymentMethods'] as $pm){
                            $mod = isset($pm['module']) ? $pm['module'] : '';
                            if($mod !== ''){
                                $orderPaymentMethods[$mod] = (isset($pm['displayName']) && $pm['displayName'] !== '') ? $pm['displayName'] : $mod;
                            }
                        }
                    }
                }
            }
            catch (Exception $e){
                // Non-fatal — the field falls back to a manual text input.
            }

            // Active admin users for the sync report recipient dropdown
            $syncReportAdmins = Capsule::table('tbladmins')
                ->where('disabled', 0)
                ->orderBy('firstname')
                ->orderBy('lastname')
                ->get(['id', 'firstname', 'lastname', 'email']);

            $syncCronFrequency = rsGetSettings('sync_cron_frequency');

            $excludedProducts = explode(',', $excludedProducts);

            //get all product groups
            $productGroups = Capsule::table("tblproductgroups")
                        ->select('id','name')
                        ->get();

            //get all currencies
            $currenciesResponse = localAPI('GetCurrencies', []);
            $currencies = [];

            if($currenciesResponse['result'] == 'success'){
                $currencies = $currenciesResponse['currencies']['currency'];
            }

            /*get all products*/
            $apiProducts = \Inventory_API::fetchProducts(true);

            /*get existing products*/
            $syncedProducts = Capsule::table("mod_reliablesite_sync")
                        ->select('inventory_id','product_id','skip_price_sync')
                        ->join('tblproducts', 'tblproducts.id','=', 'mod_reliablesite_sync.product_id')
                        ->get();

            $existingProducts = [];
            $skipPriceSyncProducts = [];
            if($syncedProducts){
                foreach($syncedProducts as $syncedPro){
                    $existingProducts[$syncedPro->inventory_id] = $syncedPro->product_id;
                    if(!empty($syncedPro->skip_price_sync)){
                        $skipPriceSyncProducts[] = $syncedPro->inventory_id;
                    }
                }
            }

            ?>
            <?php echo rs_adminNavTabs($modulelink, 'products'); ?>
            <div class="panel panel-info" id="catalog-setup">
                <div class="panel-heading"><h3 class="panel-title">Set up your catalog</h3></div>
                <div class="panel-body">
                    <p>Work through these steps in order. Nothing is imported until you run a sync.</p>
                    <ol>
                        <li>Choose a <a href="#import_package_group">product group</a> (or <a href="configproductgroups.php">create one in WHMCS</a>).</li>
                        <li>Set your <a href="#import_profit_margin">server margin</a>, <a href="#import_currency_section">currencies</a>, and <a href="#import_config_style_section">option style</a>. WHMCS also needs a USD currency with an exchange rate.</li>
                        <li>Optionally review <a href="#productExclusionsBody">product exclusions</a>, then save all settings together.</li>
                        <li>Open <a href="<?php echo htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8'); ?>&amp;action=syncmanually">Manual Sync</a> to run your first import.</li>
                        <li>Copy the <a href="#sync_cron_frequency">cron command</a> to your server so stock and prices stay current.</li>
                    </ol>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <h2><i class="fa fa-download"></i> Catalog settings</h2>
                </div>
                <div class="col-md-6 text-right">
                    <a class="btn btn-default" href="<?php echo $modulelink ?>&action=viewlogs">
                        <i class="fa fa-file-text-o"></i> Logs
                    </a>
                    <a class="btn btn-success" href="<?php echo $modulelink ?>&action=syncmanually">
                        <i class="fa fa-refresh"></i> Manual Sync
                    </a>
                </div>
            </div>

            <form id="importProductSetting" method="POST" action="<?php echo $modulelink ?>&action=saveimportproductsetting">

                <!-- Product Configuration Section -->
                <div class="row mt-4">
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">
                                <h4 class="panel-title"><i class="fa fa-cog"></i> Product Configuration</h4>
                            </div>
                            <div class="panel-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="order_hostname_base">Server Hostname Base</label>
                                            <input type="text" class="form-control" id="order_hostname_base" name="order_hostname_base" autocomplete="off" value="<?php echo htmlspecialchars($orderHostnameBase); ?>" placeholder="dedicados.linknacional.com">
                                            <span class="help-block">Generated hostname for orders without one: <code>srv-&lt;serviceid&gt;.&lt;base&gt;</code>. Lowercase FQDN, no underscores.</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="import_package_group">Product Group</label>
                                            <select class="form-control" id="import_package_group" name="import_package_group">
                                                <option value="">Please Select</option>
                                                <?php foreach($productGroups as $productGroup): ?>
                                                    <option value="<?php echo $productGroup->id; ?>" <?php echo ($productGroup->id == $importPackageGroup) ? 'selected' : ''; ?>>
                                                        <?php echo $productGroup->name; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="import_profit_margin">
                                                Price Adjustment <span id="import_profit_margin_unit">(<?php echo $importMarginType === 'fixed' ? '$' : '%'; ?>)</span>
                                            </label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" id="import_profit_margin" name="import_profit_margin" autocomplete="off" value="<?php echo htmlspecialchars($importProfitMargin); ?>" placeholder="<?php echo $importMarginType === 'fixed' ? 'e.g. 5 or -5' : 'e.g. 10 or -5'; ?>">
                                                <span class="input-group-btn rs-margin-toggle">
                                                    <label class="btn btn-default<?php echo $importMarginType === 'percentage' ? ' active' : ''; ?>" data-margin-type="percentage">
                                                        <input type="radio" name="import_margin_type" value="percentage" autocomplete="off" <?php echo $importMarginType === 'percentage' ? 'checked' : ''; ?>><span>%</span>
                                                    </label>
                                                    <label class="btn btn-default<?php echo $importMarginType === 'fixed' ? ' active' : ''; ?>" data-margin-type="fixed">
                                                        <input type="radio" name="import_margin_type" value="fixed" autocomplete="off" <?php echo $importMarginType === 'fixed' ? 'checked' : ''; ?>><span>$</span>
                                                    </label>
                                                </span>
                                            </div>
                                            <style>
                                                .rs-margin-toggle > label.btn {
                                                    margin-bottom: 0;
                                                    display: inline-flex;
                                                    align-items: center;
                                                    justify-content: center;
                                                    min-width: 38px;
                                                }
                                                .rs-margin-toggle > label.btn > input[type="radio"] {
                                                    position: absolute;
                                                    clip: rect(0,0,0,0);
                                                    pointer-events: none;
                                                    opacity: 0;
                                                }
                                            </style>
                                            <span class="help-block" id="import_profit_margin_help">
                                                <?php if ($importMarginType === 'fixed'): ?>
                                                    Flat USD amount added to each imported price. Use a negative value to discount. Set to 0 to import at cost.
                                                <?php else: ?>
                                                    Percentage markup applied to each imported price. Use a negative value to discount. Set to 0 to import at cost.
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <div class="checkbox">
                                                <label>
                                                    <input type="checkbox" id="import_config_margin_mode" name="import_config_margin_mode" value="custom" <?php echo $importConfigMarginMode === 'custom' ? 'checked' : ''; ?>>
                                                    Use a separate margin for config options
                                                    <i class="fa fa-question-circle text-muted" data-toggle="tooltip" data-placement="right" title="Config options (additional IPs, DDoS profiles, rDNS, etc.) use the same margin as servers by default. Enable this to apply their own markup &mdash; for example 0% so add-ons are not inflated by the server margin and made to look overpriced."></i>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6" id="config_margin_fields" style="<?php echo $importConfigMarginMode === 'custom' ? '' : 'display:none;'; ?>">
                                        <div class="form-group">
                                            <label for="import_config_profit_margin">
                                                Config Option Price Adjustment <span id="import_config_profit_margin_unit">(<?php echo $importConfigMarginType === 'fixed' ? '$' : '%'; ?>)</span>
                                            </label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" id="import_config_profit_margin" name="import_config_profit_margin" autocomplete="off" value="<?php echo htmlspecialchars($importConfigProfitMargin); ?>" placeholder="<?php echo $importConfigMarginType === 'fixed' ? 'e.g. 5 or -5' : 'e.g. 10 or -5'; ?>">
                                                <span class="input-group-btn rs-margin-toggle">
                                                    <label class="btn btn-default<?php echo $importConfigMarginType === 'percentage' ? ' active' : ''; ?>" data-config-margin-type="percentage">
                                                        <input type="radio" name="import_config_margin_type" value="percentage" autocomplete="off" <?php echo $importConfigMarginType === 'percentage' ? 'checked' : ''; ?>><span>%</span>
                                                    </label>
                                                    <label class="btn btn-default<?php echo $importConfigMarginType === 'fixed' ? ' active' : ''; ?>" data-config-margin-type="fixed">
                                                        <input type="radio" name="import_config_margin_type" value="fixed" autocomplete="off" <?php echo $importConfigMarginType === 'fixed' ? 'checked' : ''; ?>><span>$</span>
                                                    </label>
                                                </span>
                                            </div>
                                            <span class="help-block" id="import_config_profit_margin_help">
                                                <?php if ($importConfigMarginType === 'fixed'): ?>
                                                    Flat USD amount added to each config option price. Use a negative value to discount. Set to 0 to import at cost.
                                                <?php else: ?>
                                                    Percentage markup applied to each config option price. Use a negative value to discount. Set to 0 to import at cost.
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="import_setup_fee_default">Default Setup Fee</label>
                            <input type="text" class="form-control" id="import_setup_fee_default" name="import_setup_fee_default" autocomplete="off" value="<?php echo htmlspecialchars($importSetupFeeDefault); ?>" placeholder="e.g. 499.95">
                            <span class="help-block">Applied to all products unless you override it in the table below. Leave blank for no setup fee; set 0.00 for free setup.</span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="alert alert-info" style="margin-top: 25px;">
                            Use the per-product fields below to set custom setup fees or free setup on specific servers.
                        </div>
                    </div>
                </div>

                <!-- Currency & Display Section -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="panel panel-default" id="import_currency_section">
                            <div class="panel-heading">
                                <h4 class="panel-title"><i class="fa fa-usd"></i> Currency Settings</h4>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label>Select Currencies</label>
                                    <div class="checkbox-grid">
                                        <?php foreach($currencies as $currency): ?>
                                            <label class="checkbox-inline">
                                                <input type="checkbox" value="<?php echo $currency['id']; ?>" name="import_currency_code[]" <?php echo (in_array($currency['id'], $importCurrencyCode)) ? 'checked' : ''; ?>>
                                                <?php echo $currency['code']; ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="panel panel-default" id="import_config_style_section">
                            <div class="panel-heading">
                                <h4 class="panel-title"><i class="fa fa-list"></i> Display Options</h4>
                            </div>
                            <div class="panel-body">
                                <div class="form-group">
                                    <label>Configurable Options Style</label>
                                    <div class="radio-group">
                                        <label class="radio-inline">
                                            <input type="radio" value="dropdown" name="import_config_style" <?php echo ($importConfigStyle=='dropdown') ? 'checked' : ''; ?>>
                                            Dropdown
                                        </label>
                                        <label class="radio-inline">
                                            <input type="radio" value="radio" name="import_config_style" <?php echo ($importConfigStyle=='radio') ? 'checked' : ''; ?>>
                                            Radio
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order API Section -->
                <div class="row">
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">
                                <h4 class="panel-title"><i class="fa fa-paper-plane"></i> Order payment preference</h4>
                            </div>
                            <div class="panel-body">
                                <div class="form-group mb-0">
                                    <label for="order_default_payment_method">Default Payment Method</label>
                                    <?php if(!empty($orderPaymentMethods)): ?>
                                        <select class="form-control" id="order_default_payment_method" name="order_default_payment_method">
                                            <option value="">-- None --</option>
                                            <?php foreach($orderPaymentMethods as $pmModule => $pmName): ?>
                                                <option value="<?php echo htmlspecialchars($pmModule, ENT_QUOTES); ?>" <?php echo ($pmModule === $orderDefaultPaymentMethod) ? 'selected' : ''; ?>><?php echo htmlspecialchars($pmName); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input type="text" class="form-control" id="order_default_payment_method" name="order_default_payment_method" value="<?php echo htmlspecialchars($orderDefaultPaymentMethod, ENT_QUOTES); ?>" placeholder="e.g. banktransfer">
                                        <span class="help-block">Could not load gateways from the Order API right now &mdash; enter the gateway module name manually.</span>
                                    <?php endif; ?>
                                    <span class="help-block">Pre-selected when creating orders from the <strong>Pending Orders</strong> tab. Can be overridden per order.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sync Schedule Section -->
                <div class="row">
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">
                                <h4 class="panel-title"><i class="fa fa-terminal"></i> Sync Schedule</h4>
                            </div>
                            <div class="panel-body">
                                <p class="text-muted mb-3">Generate a cron command to schedule automated product syncs. Copy the command below and add it to your server's cron jobs via your web hosting control panel or <code>crontab -e</code>.</p>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label for="sync_cron_frequency">Sync Frequency</label>
                                            <select class="form-control" id="sync_cron_frequency" name="sync_cron_frequency">
                                                <option value="*/15 * * * *" <?php echo ($syncCronFrequency == '*/15 * * * *') ? 'selected' : ''; ?>>Every 15 minutes</option>
                                                <option value="*/30 * * * *" <?php echo ($syncCronFrequency == '*/30 * * * *') ? 'selected' : ''; ?>>Every 30 minutes</option>
                                                <option value="0 * * * *" <?php echo ($syncCronFrequency == '0 * * * *') ? 'selected' : ''; ?>>Every hour</option>
                                                <option value="0 */2 * * *" <?php echo ($syncCronFrequency == '0 */2 * * *') ? 'selected' : ''; ?>>Every 2 hours</option>
                                                <option value="0 */6 * * *" <?php echo ($syncCronFrequency == '0 */6 * * *') ? 'selected' : ''; ?>>Every 6 hours</option>
                                                <option value="0 */12 * * *" <?php echo ($syncCronFrequency == '0 */12 * * *') ? 'selected' : ''; ?>>Every 12 hours</option>
                                                <option value="0 0 * * *" <?php echo ($syncCronFrequency == '0 0 * * *') ? 'selected' : ''; ?>>Once daily (midnight)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label>Cron Command</label>
                                            <?php
                                                // Try WHMCS's configured PHP path first, fall back to /usr/bin/php
                                                $phpPath = Capsule::table('tblconfiguration')
                                                    ->where('setting', 'PHPPath')
                                                    ->value('value');
                                                if (empty($phpPath)) {
                                                    $phpPath = '/usr/bin/php';
                                                }
                                                $freq = $syncCronFrequency ?: '*/15 * * * *';
                                                $cronPath = dirname(__DIR__, 2) . '/crons/cron.php';
                                                $cronCommandSuffix = ' ' . $phpPath . ' -q ' . $cronPath;
                                            ?>
                                            <div class="cron-command-box">
                                                <code id="cronCommandDisplay" data-cron-suffix="<?php echo htmlspecialchars($cronCommandSuffix, ENT_QUOTES); ?>"><?php echo htmlspecialchars($freq . $cronCommandSuffix); ?></code>
                                                <button type="button" id="cronCopyBtn" class="btn btn-sm btn-default cron-copy-btn" title="Copy to clipboard">
                                                    <i class="fa fa-clipboard"></i> Copy
                                                </button>
                                            </div>
                                            <span class="help-block"><i class="fa fa-info-circle"></i> Our API only updates stock data every 10-15 minutes. Running more frequently than 15 minutes will not provide additional benefit and may slow down your portal on smaller servers.</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label>
                                                <input type="checkbox" value="yes" name="import_enable_cron_email" <?php echo ($importEnableCronEmail=='yes') ? 'checked' : ''; ?>>
                                                Enable Sync Email Report
                                            </label>
                                            <span class="help-block">Receive an email notification each time the sync runs (scheduled or manual).</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="form-group mb-0">
                                            <label>Sync Report Recipient</label>
                                            <select class="form-control" name="import_sync_admin_id">
                                                <option value="0"<?php echo $importSyncAdminId === 0 ? ' selected' : ''; ?>>All administrators (System Emails enabled)</option>
                                                <?php foreach ($syncReportAdmins as $admin): ?>
                                                    <?php $adminLabel = trim($admin->firstname . ' ' . $admin->lastname); ?>
                                                    <option value="<?php echo (int) $admin->id; ?>"<?php echo $importSyncAdminId === (int) $admin->id ? ' selected' : ''; ?>><?php echo htmlspecialchars(($adminLabel !== '' ? $adminLabel : $admin->email) . ' (' . $admin->email . ')'); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="help-block">Who receives the sync report. "All administrators" emails every WHMCS admin with System Emails enabled; selecting a specific admin sends only to them.</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Product Exclusions Section (accordion, closed by default) -->
                <div class="row">
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading" style="cursor:pointer;" data-toggle="collapse" data-target="#productExclusionsBody">
                                <h4 class="panel-title">
                                    <i class="fa fa-ban"></i> Product Exclusions
                                    <i class="fa fa-chevron-down pull-right" id="productExclusionsChevron"></i>
                                </h4>
                            </div>
                            <div class="panel-body collapse" id="productExclusionsBody">
                                <p>Checked products are excluded from import. Uncheck a product to include it on the next sync.</p>
                                <div class="table-toolbar mb-3">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="input-group">
                                                <span class="input-group-addon"><i class="fa fa-search"></i></span>
                                                <input type="text" class="form-control" id="productSearch" placeholder="Search products...">
                                            </div>
                                        </div>
                                        <div class="col-md-6 text-right">
                                            <div class="btn-group btn-group-sm" id="stockFilterGroup">
                                                <button type="button" class="btn btn-default active" data-filter="all">All</button>
                                                <button type="button" class="btn btn-default" data-filter="instock">In Stock</button>
                                                <button type="button" class="btn btn-default" data-filter="outofstock">Out of Stock</button>
                                            </div>
                                            <span id="stockSummary" class="text-muted"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered" id="productTable">
                                        <thead>
                                            <tr>
                                                <th class="text-center" style="width: 40px;">
                                                    <input type="checkbox" id="chkAllProduct" aria-label="Select all products for exclusion">
                                                </th>
                                                <th style="width: 50px;">#</th>
                                                <th>Product Name</th>
                                                <th class="text-center" style="width: 140px;" title="When enabled, the sync updates stock for this product but leaves the WHMCS price untouched so you can set custom pricing.">Skip Price Sync</th>
                                                <th class="text-center" style="width: 150px;" title="Leave blank to use the default setup fee or enter 0 for free setup.">Setup Fee</th>
                                                <th class="text-center" style="width: 100px;">Stock</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $no = 1;
                                            foreach($apiProducts as $key => $apiProduct):
                                                $stockVal = (int)($apiProduct['stock'] ?? 0);
                                                $stockBadge = $stockVal > 0 ? 'badge-success' : 'badge-default';
                                                $productId = $apiProduct['product_id'];
                                                ?>
                                                <tr data-stock="<?php echo $stockVal; ?>">
                                                    <td class="text-center">
                                                        <input type="checkbox" class="chkProduct" name="import_excluded_products[]" value="<?php echo $productId; ?>" <?php echo (in_array($productId, $excludedProducts)) ? 'checked' : ''; ?>>
                                                    </td>
                                                    <td><?php echo $no; ?></td>
                                                    <td>
                                                        <?php if(isset($existingProducts[$productId])): ?>
                                                            <a target="_blank" href="configproducts.php?action=edit&id=<?php echo $existingProducts[$productId]; ?>">
                                                                <i class="fa fa-external-link text-muted mr-1"></i><?php echo htmlspecialchars($apiProduct['description']); ?>
                                                            </a>
                                                        <?php else: ?>
                                                            <?php echo htmlspecialchars($apiProduct['description']); ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if(isset($existingProducts[$productId])): ?>
                                                            <input type="checkbox" class="chkSkipPriceSync" name="skip_price_sync[]" value="<?php echo $productId; ?>" <?php echo (in_array($productId, $skipPriceSyncProducts)) ? 'checked' : ''; ?>>
                                                        <?php else: ?>
                                                            <span class="text-muted" title="Product not synced yet">&mdash;</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <input type="text" class="form-control input-sm text-right" name="setup_fee_override[<?php echo $productId; ?>]" value="<?php echo htmlspecialchars(isset($importSetupFeeOverrides[$productId]) ? $importSetupFeeOverrides[$productId] : ''); ?>" placeholder="Default">
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge <?php echo $stockBadge; ?>"><?php echo $stockVal; ?></span>
                                                    </td>
                                                </tr>
                                                <?php
                                                $no++;
                                            endforeach;
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-12">
                        <div class="text-right">
                            <input type="submit" id="btnImportSetting" value="Save Settings" class="btn btn-primary btn-lg">
                        </div>
                    </div>
                </div>
            </form>

            <style>
                .cron-command-box {
                    background: #1e2a33;
                    border: 1px solid #3a4a5a;
                    border-radius: 4px;
                    padding: 12px 16px;
                    margin-bottom: 10px;
                }
                .cron-command-box code {
                    color: #8bc34a;
                    font-size: 13px;
                    white-space: pre-wrap;
                    word-break: break-all;
                    background: none;
                    padding: 0;
                }
                .checkbox-grid {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 12px;
                }
                .checkbox-inline {
                    margin-right: 15px;
                }
                .table-toolbar .input-group {
                    max-width: 300px;
                }
                .panel-title .fa {
                    margin-right: 8px;
                }
            </style>



            <?php


            if(empty($errors)){
                ?>

                <script type="text/javascript">

                    jQuery(document).ready(function(){

                        // --- Sync Schedule: live cron command + copy ---
                        var $cronDisplay = jQuery('#cronCommandDisplay');
                        var cronSuffix = $cronDisplay.data('cron-suffix') || '';

                        jQuery('#sync_cron_frequency').on('change', function() {
                            $cronDisplay.text(jQuery(this).val() + cronSuffix);
                        });

                        jQuery('#cronCopyBtn').on('click', function() {
                            var $btn = jQuery(this);
                            var text = $cronDisplay.text();
                            var originalHtml = $btn.html();
                            var done = function(success) {
                                $btn.html(success
                                    ? '<i class="fa fa-check"></i> Copied'
                                    : '<i class="fa fa-times"></i> Failed');
                                if (success) $btn.addClass('copied');
                                setTimeout(function() {
                                    $btn.html(originalHtml).removeClass('copied');
                                }, 1500);
                            };
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(text).then(function() {
                                    done(true);
                                }, function() {
                                    done(false);
                                });
                            } else {
                                // Fallback for older browsers / non-HTTPS
                                var ta = document.createElement('textarea');
                                ta.value = text;
                                ta.setAttribute('readonly', '');
                                ta.style.position = 'absolute';
                                ta.style.left = '-9999px';
                                document.body.appendChild(ta);
                                ta.select();
                                var ok = false;
                                try { ok = document.execCommand('copy'); } catch (e) {}
                                document.body.removeChild(ta);
                                done(ok);
                            }
                        });

                        // --- Product Search ---
                        jQuery('#productSearch').on('keyup', function() {
                            applyFilters();
                        });

                        // --- 3-State Stock Filter ---
                        var currentStockFilter = 'all';

                        jQuery('#stockFilterGroup button').click(function() {
                            jQuery('#stockFilterGroup button').removeClass('active');
                            jQuery(this).addClass('active');
                            currentStockFilter = jQuery(this).data('filter');
                            applyFilters();
                        });

                        function updateStockSummary() {
                            var allRows = jQuery('#productTable tbody tr');
                            var total = allRows.length;
                            var inStock = allRows.filter(function() {
                                return parseInt(jQuery(this).data('stock')) > 0;
                            }).length;
                            var filterLabel = '';
                            if (currentStockFilter === 'instock') filterLabel = ' (showing in-stock only)';
                            else if (currentStockFilter === 'outofstock') filterLabel = ' (showing out-of-stock only)';
                            jQuery('#stockSummary').text(inStock + ' of ' + total + ' products in stock' + filterLabel);
                        }

                        function applyFilters() {
                            var searchText = jQuery('#productSearch').val().toLowerCase();
                            jQuery('#productTable tbody tr').each(function() {
                                var stock = parseInt(jQuery(this).data('stock'));
                                var rowText = jQuery(this).text().toLowerCase();
                                var matchesSearch = rowText.indexOf(searchText) !== -1;
                                var matchesStock = true;
                                if (currentStockFilter === 'instock') matchesStock = stock > 0;
                                else if (currentStockFilter === 'outofstock') matchesStock = stock === 0;
                                jQuery(this).toggle(matchesSearch && matchesStock);
                            });
                            updateStockSummary();
                        }

                        updateStockSummary();

                        // --- Margin type toggle (percentage / fixed USD) ---
                        jQuery('input[name="import_margin_type"]').on('change', function() {
                            var type = jQuery(this).val();
                            jQuery('label[data-margin-type]').removeClass('active');
                            jQuery('label[data-margin-type="' + type + '"]').addClass('active');
                            if (type === 'fixed') {
                                jQuery('#import_profit_margin_unit').text('($)');
                                jQuery('#import_profit_margin').attr('placeholder', 'e.g. 5 or -5');
                                jQuery('#import_profit_margin_help').text('Flat USD amount added to each imported price. Use a negative value to discount. Set to 0 to import at cost.');
                            } else {
                                jQuery('#import_profit_margin_unit').text('(%)');
                                jQuery('#import_profit_margin').attr('placeholder', 'e.g. 10 or -5');
                                jQuery('#import_profit_margin_help').text('Percentage markup applied to each imported price. Use a negative value to discount. Set to 0 to import at cost.');
                            }
                        });

                        // --- Config option margin: show/hide separate margin fields ---
                        jQuery('#import_config_margin_mode').on('change', function() {
                            jQuery('#config_margin_fields').toggle(this.checked);
                        });

                        // --- Bootstrap tooltips (help icons) ---
                        if (jQuery.fn.tooltip) {
                            jQuery('[data-toggle="tooltip"]').tooltip();
                        }

                        // --- Config option margin type toggle (percentage / fixed USD) ---
                        jQuery('input[name="import_config_margin_type"]').on('change', function() {
                            var type = jQuery(this).val();
                            jQuery('label[data-config-margin-type]').removeClass('active');
                            jQuery('label[data-config-margin-type="' + type + '"]').addClass('active');
                            if (type === 'fixed') {
                                jQuery('#import_config_profit_margin_unit').text('($)');
                                jQuery('#import_config_profit_margin').attr('placeholder', 'e.g. 5 or -5');
                                jQuery('#import_config_profit_margin_help').text('Flat USD amount added to each config option price. Use a negative value to discount. Set to 0 to import at cost.');
                            } else {
                                jQuery('#import_config_profit_margin_unit').text('(%)');
                                jQuery('#import_config_profit_margin').attr('placeholder', 'e.g. 10 or -5');
                                jQuery('#import_config_profit_margin_help').text('Percentage markup applied to each config option price. Use a negative value to discount. Set to 0 to import at cost.');
                            }
                        });

                        // --- Accordion chevron toggle ---
                        jQuery('#productExclusionsBody').on('show.bs.collapse', function() {
                            jQuery('#productExclusionsChevron').removeClass('fa-chevron-down').addClass('fa-chevron-up');
                        }).on('hide.bs.collapse', function() {
                            jQuery('#productExclusionsChevron').removeClass('fa-chevron-up').addClass('fa-chevron-down');
                        });

                        // --- Check All (only visible rows) ---
                        jQuery('#chkAllProduct').change(function() {
                            jQuery('#productTable tbody tr:visible .chkProduct').prop('checked', this.checked);
                        });

                        // --- Re-check all when filter changes ---
                        jQuery('#productSearch').on('keyup change', function() {
                            var anyUnchecked = jQuery('#productTable tbody tr:visible .chkProduct:not(:checked)').length > 0;
                            jQuery('#chkAllProduct').prop('checked', !anyUnchecked);
                            jQuery('#chkAllProduct').prop('indeterminate', anyUnchecked && jQuery('#productTable tbody tr:visible .chkProduct:checked').length > 0);
                        });
                        jQuery("form#importProductSetting").submit(function(e){
                            e.preventDefault();

                            var btn = jQuery("form#importProductSetting input#btnImportSetting");

                            btn.attr('disabled',true);
                            var oldBtnHtml = btn.val();

                            btn.val('Saving...');

                            var url = jQuery(this).attr('action');
                            var data = jQuery(this).serialize();

                            $.ajax({
                                url : url,
                                method : "post",
                                data : data
                            }).done(function (result) {
                                if(result.success == 1){

                                    swal({
                                            title: "Success",
                                            text: "Setting saved successfully!",
                                            type: "success"
                                        }
                                    );

                                }
                                else{
                                    swal(
                                        'Error',
                                        result.errors.join("\n"),
                                        'error'
                                    );
                                }

                                btn.val(oldBtnHtml);
                                btn.attr('disabled',false);

                            });
                        });
                    });
                </script>
                <?php
            }
            else{
                ?>
                <div class="alert alert-danger"><?php echo $errors[0]; ?></div>
                <?php
            }

        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function syncmanually($vars)
    {
        try{
            $LANG = $vars['_lang'];
            $modulelink = $vars['modulelink'];
            $sync = isset($_REQUEST['sync']) ? $_REQUEST['sync'] : '';

            $log = "";
            if($sync == 'yes'){
                try {
                    rs_acquire_sync_lock();
                } catch (Exception $e) {
                    $log = "[ReliableSite Sync] ERROR: " . $e->getMessage() . "\n";
                }

                if (empty($log)) {
                    try {
                        $inventorySyncProduct = rs_getInventorySyncProductObj();
                        $log = $inventorySyncProduct->sync(true);
                    } finally {
                        rs_release_sync_lock();
                    }
                }
            }

            ?>
            <?php echo rs_adminNavTabs($modulelink, 'products'); ?>
            <div class="row">
                <div class="col-lg-6">
                    <h2>Run product sync</h2>
                </div>
                <div class="col-lg-6 text-right">
                    <a class="btn btn-default" href="<?php echo htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8'); ?>&amp;action=products">Products / Settings</a>
                    <a class="btn btn-default" href="<?php echo htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8'); ?>&amp;action=viewlogs">Sync logs</a>
                </div>
            </div>
            <div class="alert alert-warning">
                <strong>Allow time for this run.</strong> A sync may take 30 minutes or longer. Keep this page open until the result appears; do not reload or submit it twice.
            </div>
            <form method="post" action="<?php echo $modulelink ?>&action=syncmanually&sync=yes">
                <div class="panel panel-default">
                    <div class="panel-body">
                        <p>Update imported products, stock, pricing, and configurable options from ReliableSite now. Automated syncs use the schedule configured in Products / Settings.</p>
                        <button class="btn btn-primary" type="submit">Run sync</button>
                    </div>
                </div>
            </form>
            <?php
            if(!empty($log)){
                ?>
                <pre><?php echo $log ?></pre>
                <?php
            }
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function viewlogs($vars)
    {
        try{
            $LANG = $vars['_lang'];
            $modulelink = $vars['modulelink'];

            $logs = Capsule::table('mod_reliablesite_sync_logs')->orderBy('date', 'DESC')->get();



            ?>
            <?php echo rs_adminNavTabs($modulelink, 'products'); ?>
            <div class="row">
                <div class="col-lg-6">
                    <h2>Sync logs</h2>
                </div>
                <div class="col-lg-6 text-right">
                    <a class="btn btn-default" href="<?php echo htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8'); ?>&amp;action=products">Products / Settings</a>
                    <a class="btn btn-default" href="<?php echo htmlspecialchars($modulelink, ENT_QUOTES, 'UTF-8'); ?>&amp;action=syncmanually">Run product sync</a>
                </div>
            </div>


            <table class="datatable" width="100%">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Log</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                if(count($logs) > 0){
                    foreach($logs as $log){
                    ?>
                    <tr>
                        <td><?php echo date('Y-m-d H:i:s', $log->date) ?></td>
                        <td><button type="button" class="btn btn-default" aria-expanded="false" onclick="showLog(<?php echo (int) $log->id ?>, this);">Show details</button></td>
                    </tr>
                        <tr id="log-<?php echo $log->id ?>" style="display:none;">
                            <td colspan="2"><pre><?php echo $log->log ?></pre>
                        </td>
                    </tr>
                    <?php
                    }
                }
                else{
                    ?>
                    <tr>
                        <td colspan="2" class="text-center">No logs found.</td>
                    </tr>
                <?php
                }
                ?>
                </tbody>
            </table>
            <script>
                function showLog(id, button) {
                    var details = $('#log-' + id);
                    details.toggle();
                    var visible = details.is(':visible');
                    button.textContent = visible ? 'Hide details' : 'Show details';
                    button.setAttribute('aria-expanded', visible ? 'true' : 'false');
                }
            </script>

            <?php
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    /**
     * Brian AI web-chat tab. Renders a self-contained chat UI that proxies each
     * message through the module's own `action=brianchat` endpoint (so the API
     * key stays server-side). Conversation state lives server-side keyed by
     * sessionId; the browser only echoes sessionId/assignmentId back each turn.
     */
    public function brianai($vars)
    {
        $modulelink = $vars['modulelink'];

        // Surface a clear warning if the reseller API key hasn't been configured, plus any
        // non-blocking problems (malformed key, ignored base URL) that would otherwise only
        // show up as an opaque 401/404 at request time.
        $brianClient = rs_getBrianAPIObj();
        $keyErrors = $brianClient->getErrors();
        $keyConfigured = empty($keyErrors);
        $keyWarnings = $brianClient->getWarnings();

        ?>
        <?php echo rs_adminNavTabs($modulelink, 'brianai'); ?>

        <h2><i class="fa fa-magic"></i> Brian AI</h2>
        <p class="text-muted">Ask Brian — the ReliableSite sales engineer — about products, sizing and recommendations. Conversations are private to your reseller account.</p>

        <?php if (!$keyConfigured): ?>
            <div class="alert alert-danger">
                <i class="fa fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars(implode(' ', $keyErrors)); ?>
                Set your API Key under this module's configuration to use Brian AI.
            </div>
        <?php endif; ?>

        <?php foreach ($keyWarnings as $keyWarning): ?>
            <div class="alert alert-warning">
                <i class="fa fa-exclamation-triangle"></i> <?php echo htmlspecialchars($keyWarning); ?>
            </div>
        <?php endforeach; ?>

        <?php
        $chat = rs_brian_chat_settings();
        $billingBaseUrl = rs_brian_chat_billing_base_url();
        $chatEndpoint = ($billingBaseUrl !== '' ? $billingBaseUrl : '<your-whmcs-url>') . '/index.php?m=rspanel&action=chat';
        $urlProblem = rs_brian_chat_billing_url_problem($billingBaseUrl);
        $currencies = array();
        try {
            $currencies = Capsule::table('tblcurrencies')->orderBy('code')->get();
        } catch (\Exception $e) {
            $currencies = array();
        }
        ?>

        <div class="panel panel-default" style="margin-bottom:20px;">
            <div class="panel-heading" style="cursor:pointer;" id="rsChatToggle">
                <strong><i class="fa fa-comments-o"></i> Customer-Facing Sales Assistant</strong>
                <span class="label label-<?php echo $chat['enabled'] ? 'success' : 'default'; ?>" style="margin-left:8px;">
                    <?php echo $chat['enabled'] ? 'Enabled' : 'Disabled'; ?>
                </span>
                <span class="pull-right"><i class="fa fa-chevron-down" id="rsChatChevron"></i></span>
            </div>
            <div class="panel-body" id="rsChatPanel" style="display:<?php echo $chat['enabled'] ? 'block' : 'none'; ?>;">
                <p class="text-muted">
                    Publishes a branded AI sales assistant your own website can call. Visitors chat on your site;
                    the assistant answers as your company, quotes your WHMCS prices and links straight into your cart.
                    It can only recommend products that are synced and in stock in this WHMCS install.
                </p>

                <?php if ($urlProblem !== ''): ?>
                    <div class="alert alert-warning">
                        <i class="fa fa-exclamation-triangle"></i>
                        The assistant cannot be used because <?php echo htmlspecialchars($urlProblem); ?>.
                        It reads your catalog over the public internet, so replies would come back with no prices
                        and no purchase links. Fix the System URL under <em>Setup &rarr; General Settings</em> first.
                    </div>
                <?php endif; ?>

                <form id="rsChatSettings" method="POST" action="<?php echo $modulelink ?>&action=savebrianchatsetting">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="chat_enabled" value="1" <?php echo $chat['enabled'] ? 'checked' : ''; ?>>
                                    Enable the sales assistant endpoint
                                </label>
                            </div>

                            <div class="form-group">
                                <label for="rsChatAgentName">Assistant name</label>
                                <input type="text" class="form-control" id="rsChatAgentName" name="chat_agent_name"
                                       maxlength="50" value="<?php echo htmlspecialchars($chat['agent_name']); ?>">
                                <span class="help-block">The name the assistant introduces itself with on your site.</span>
                            </div>

                            <div class="form-group">
                                <label for="rsChatCompanyName">Company name</label>
                                <input type="text" class="form-control" id="rsChatCompanyName" name="chat_company_name"
                                       maxlength="100" value="<?php echo htmlspecialchars($chat['company_name']); ?>">
                                <span class="help-block">The brand the assistant sells as. Defaults to your WHMCS company name.</span>
                            </div>

                            <div class="form-group">
                                <label for="rsChatCurrency">Quote prices in</label>
                                <select class="form-control" id="rsChatCurrency" name="chat_currency">
                                    <option value="">Store default currency</option>
                                    <?php foreach ($currencies as $currency): ?>
                                        <option value="<?php echo htmlspecialchars($currency->code); ?>"
                                            <?php echo ($chat['currency'] === $currency->code) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($currency->code); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="rsChatOrigins">Allowed websites</label>
                                <textarea class="form-control" id="rsChatOrigins" name="chat_allowed_origins" rows="4"
                                          placeholder="https://www.example.com&#10;*.example.com"><?php echo htmlspecialchars(implode("\n", $chat['allowed_origins'])); ?></textarea>
                                <span class="help-block">
                                    One website per line. Browsers on any other site are refused.
                                    <code>*.example.com</code> covers every subdomain. This WHMCS install is always allowed.
                                </span>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="rsChatRateLimit">Messages per visitor</label>
                                        <input type="number" class="form-control" id="rsChatRateLimit" name="chat_rate_limit"
                                               min="1" max="1000" value="<?php echo (int) $chat['rate_limit']; ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="rsChatRateWindow">Per (seconds)</label>
                                        <input type="number" class="form-control" id="rsChatRateWindow" name="chat_rate_window"
                                               min="60" max="86400" value="<?php echo (int) $chat['rate_window']; ?>">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="rsChatDailyCap">Daily message cap for this store</label>
                                <input type="number" class="form-control" id="rsChatDailyCap" name="chat_daily_cap"
                                       min="0" max="100000" value="<?php echo (int) $chat['daily_cap']; ?>">
                                <span class="help-block">Total messages accepted per 24 hours. 0 means no cap.</span>
                            </div>

                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="chat_trust_proxy" value="1" <?php echo $chat['trust_proxy'] ? 'checked' : ''; ?>>
                                    This WHMCS install sits behind Cloudflare or a reverse proxy
                                </label>
                                <span class="help-block">
                                    Reads the visitor IP from forwarded headers so rate limits apply per visitor
                                    rather than per proxy. Leave off if WHMCS is reached directly.
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Your endpoint</label>
                        <input type="text" class="form-control" readonly onclick="this.select();"
                               value="POST <?php echo htmlspecialchars($chatEndpoint); ?>">
                        <span class="help-block">
                            Send <code>{"message": "...", "sessionId": "...", "assignmentId": "..."}</code> as JSON and render
                            <code>response</code> from the reply, echoing <code>sessionId</code> and <code>assignmentId</code>
                            back on every following message to keep the conversation going. Your API key stays on this
                            server and is never exposed to visitors.
                        </span>
                    </div>

                    <div id="rsChatSettingsMsg"></div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-save"></i> Save Settings
                    </button>
                </form>
            </div>
        </div>

        <script>
        jQuery(function ($) {
            $('#rsChatToggle').on('click', function () {
                $('#rsChatPanel').slideToggle(120);
                $('#rsChatChevron').toggleClass('fa-chevron-down fa-chevron-up');
            });

            $('#rsChatSettings').on('submit', function (e) {
                e.preventDefault();
                var $form = $(this);
                var $btn = $form.find('button[type=submit]');
                var $msg = $('#rsChatSettingsMsg');

                $btn.prop('disabled', true);
                $msg.html('');

                $.post($form.attr('action'), $form.serialize(), null, 'json')
                    .done(function (res) {
                        if (res && res.success) {
                            $msg.html('<div class="alert alert-success">Settings saved.</div>');
                        } else {
                            var errors = (res && res.errors && res.errors.length) ? res.errors : ['Unable to save settings.'];
                            var list = $('<ul/>');
                            $.each(errors, function (i, err) { list.append($('<li/>').text(err)); });
                            $msg.html($('<div class="alert alert-danger"/>').append(list));
                        }
                    })
                    .fail(function () {
                        $msg.html('<div class="alert alert-danger">Unable to save settings. Please try again.</div>');
                    })
                    .always(function () {
                        $btn.prop('disabled', false);
                    });
            });
        });
        </script>

        <style>
            #rsBrianChat { width: 100%; }
            #rsBrianMessages {
                border: 1px solid #ddd; border-radius: 6px; background: #f7f7f9;
                height: 460px; overflow-y: auto; padding: 15px; margin-bottom: 12px;
            }
            #rsBrianMessages .rs-row { display: flex; margin-bottom: 12px; }
            #rsBrianMessages .rs-row.rs-user { justify-content: flex-end; }
            #rsBrianMessages .rs-bubble {
                max-width: 78%; padding: 9px 13px; border-radius: 14px;
                line-height: 1.45; word-wrap: break-word; white-space: normal;
                box-shadow: 0 1px 1px rgba(0,0,0,.06);
            }
            #rsBrianMessages .rs-bot .rs-bubble { background: #fff; border: 1px solid #e3e3e3; border-bottom-left-radius: 4px; }
            #rsBrianMessages .rs-user .rs-bubble { background: #4a90d9; color: #fff; border-bottom-right-radius: 4px; }
            #rsBrianMessages .rs-bot .rs-bubble a { color: #2a6496; }
            #rsBrianMessages .rs-user .rs-bubble a { color: #fff; text-decoration: underline; }
            #rsBrianMessages .rs-error .rs-bubble { background: #f2dede; border: 1px solid #ebccd1; color: #a94442; }
            #rsBrianMessages .rs-meta { font-size: 11px; color: #999; margin: 0 6px 3px; }
            #rsBrianMessages .rs-typing .rs-bubble { display: inline-flex; align-items: center; gap: 5px; }
            #rsBrianMessages .rs-typing .rs-bubble span {
                display: inline-block; width: 7px; height: 7px; border-radius: 50%;
                background: #999; animation: rsBlink 1.2s infinite;
            }
            #rsBrianMessages .rs-typing .rs-bubble span:nth-child(2) { animation-delay: .2s; }
            #rsBrianMessages .rs-typing .rs-bubble span:nth-child(3) { animation-delay: .4s; }
            @keyframes rsBlink { 0%, 80%, 100% { opacity: .25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-2px); } }
            #rsBrianForm { display: flex; gap: 8px; align-items: flex-end; }
            #rsBrianInput { flex: 1; resize: vertical; min-height: 46px; max-height: 160px; }
            #rsBrianFoot { display: flex; justify-content: space-between; align-items: center; margin-top: 6px; }
            #rsBrianCount { font-size: 11px; color: #999; }
        </style>

        <div id="rsBrianChat">
            <div id="rsBrianMessages">
                <div class="rs-row rs-bot">
                    <div>
                        <div class="rs-meta">Brian</div>
                        <div class="rs-bubble">Hi! I'm Brian, your ReliableSite sales engineer. Tell me about your workload or what you're trying to build and I'll recommend the right hardware.</div>
                    </div>
                </div>
            </div>

            <form id="rsBrianForm" autocomplete="off">
                <textarea id="rsBrianInput" class="form-control" rows="2" maxlength="2000"
                    placeholder="Ask Brian anything… (Enter to send, Shift+Enter for a new line)"<?php echo $keyConfigured ? '' : ' disabled'; ?>></textarea>
                <button type="submit" id="rsBrianSend" class="btn btn-primary"<?php echo $keyConfigured ? '' : ' disabled'; ?>>
                    <i class="fa fa-paper-plane"></i> Send
                </button>
            </form>
            <div id="rsBrianFoot">
                <button type="button" id="rsBrianNew" class="btn btn-default btn-sm"><i class="fa fa-refresh"></i> New chat</button>
                <span id="rsBrianCount">0 / 2000</span>
            </div>
        </div>

        <script>
        jQuery(function ($) {
            var modulelink = "<?php echo $modulelink; ?>";
            var $messages = $('#rsBrianMessages');
            var $input = $('#rsBrianInput');
            var $send = $('#rsBrianSend');
            var sessionId = '';
            var busy = false;

            try { sessionId = sessionStorage.getItem('rs_brian_session') || ''; } catch (e) {}

            function getAssignmentId() {
                try { return localStorage.getItem('rs_brian_assignment') || ''; } catch (e) { return ''; }
            }
            function persist(newSession, newAssignment) {
                sessionId = newSession || sessionId;
                try {
                    if (sessionId) sessionStorage.setItem('rs_brian_session', sessionId);
                    if (newAssignment) localStorage.setItem('rs_brian_assignment', newAssignment);
                } catch (e) {}
            }

            function escapeHtml(s) {
                return String(s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }
            // Escape first, then apply minimal, safe markdown (links, bold, newlines).
            function renderReply(raw) {
                var s = escapeHtml(raw);
                s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function (m, label, url) {
                    return '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
                });
                s = s.replace(/(^|[^"'>])(https?:\/\/[^\s<]+)/g, function (m, pre, url) {
                    return pre + '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + url + '</a>';
                });
                s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
                s = s.replace(/\n/g, '<br>');
                return s;
            }

            function scrollDown() { $messages.scrollTop($messages[0].scrollHeight); }

            function addBubble(role, html, meta) {
                var cls = role === 'user' ? 'rs-user' : (role === 'error' ? 'rs-bot rs-error' : 'rs-bot');
                var metaHtml = meta ? '<div class="rs-meta">' + escapeHtml(meta) + '</div>' : '';
                var $row = $('<div class="rs-row ' + cls + '"><div>' + metaHtml + '<div class="rs-bubble"></div></div></div>');
                $row.find('.rs-bubble').html(html);
                $messages.append($row);
                scrollDown();
                return $row;
            }

            function addTyping() {
                var $row = $('<div class="rs-row rs-bot rs-typing"><div><div class="rs-meta">Brian</div><div class="rs-bubble"><span></span><span></span><span></span></div></div></div>');
                $messages.append($row);
                scrollDown();
                return $row;
            }

            function setBusy(state) {
                busy = state;
                $send.prop('disabled', state);
                $send.html(state
                    ? '<i class="fa fa-spinner fa-spin"></i> Sending'
                    : '<i class="fa fa-paper-plane"></i> Send');
            }

            function send() {
                if (busy) return;
                var message = $.trim($input.val());
                if (!message) return;

                addBubble('user', escapeHtml(message), 'You');
                $input.val('');
                $('#rsBrianCount').text('0 / 2000');
                setBusy(true);
                var $typing = addTyping();

                $.ajax({
                    url: modulelink + '&action=brianchat',
                    method: 'post',
                    dataType: 'json',
                    data: { message: message, sessionId: sessionId, assignmentId: getAssignmentId() }
                }).done(function (res) {
                    $typing.remove();
                    if (res && res.success) {
                        persist(res.sessionId, res.assignmentId);
                        addBubble('bot', renderReply(res.response || ''), 'Brian');
                    } else {
                        var err = (res && res.errors && res.errors.length) ? res.errors.join(' ') : 'Something went wrong. Please try again.';
                        addBubble('error', escapeHtml(err), 'Brian');
                    }
                }).fail(function () {
                    $typing.remove();
                    addBubble('error', 'The request failed. Please try again.', 'Brian');
                }).always(function () {
                    setBusy(false);
                    $input.focus();
                });
            }

            $('#rsBrianForm').on('submit', function (e) { e.preventDefault(); send(); });

            $input.on('keydown', function (e) {
                if (e.which === 13 && !e.shiftKey) { e.preventDefault(); send(); }
            });
            $input.on('input', function () {
                $('#rsBrianCount').text(($input.val().length) + ' / 2000');
            });

            $('#rsBrianNew').on('click', function () {
                sessionId = '';
                try { sessionStorage.removeItem('rs_brian_session'); } catch (e) {}
                $messages.find('.rs-row').not(':first').remove();
                $input.focus();
            });

            $input.focus();
        });
        </script>
        <?php
    }

}
