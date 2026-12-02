<?php

namespace WHMCS\Module\Addon\rspanel\Client;
use WHMCS\Database\Capsule;
/**
 * Client Area Controller
 */
class Controller{

    /**
     * Manage Server shell.
     *
     * Renders the tabbed page shell instantly — no ReliableSite API calls.
     * Each tab's data is fetched on demand via action=tab (see overview()
     * and the other tab methods below).
     */
    public function index($vars)
    {
        $modulelink = $vars['modulelink']; // eg. addonmodules.php?module=addonmodule

        $error = '';
        $serviceId = $vars['sid'];
        $serverName = '';

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerName')
            ->where('hostingId', $serviceId)
            ->first();

        if($order){
            $serverName = $order->rsServerName;
        }
        else{
            $error = "No Server Assigned";
        }

        return array(
            'pagetitle' => 'Manage Server',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
            ),
            'templatefile' => 'index',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'csrfToken' => rs_csrf_token(),
                'error' => $error,
                'serverName' => $serverName,
            ),
        );
    }

    /**
     * Overview tab — server details, IP assignment and power controls.
     *
     * Holds the API logic that previously lived in index(); reached via
     * action=tab&tab=overview.
     */
    public function overview($vars)
    {
        $modulelink = $vars['modulelink'];

        $error = '';
        $serviceId = $vars['sid'];
        $serverDetail = [];
        $ipAddressList = [];

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId')
            ->where('hostingId', $serviceId)
            ->first();

        if($order){
            $apiObj = rs_getAPIObj();
            $getServerResp = $apiObj->getServerDetails($order->rsServerId);

            if($getServerResp['success'] == true){
                $serverDetail = $getServerResp['data']['server'];
                $hasPassword = !empty($serverDetail['password']);
                unset($serverDetail['password']);
                $ipAddressList = $getServerResp['data']['ipAddressList'];
            }
            else{
                $error = $getServerResp['errors'][0];
            }
        }
        else{
            $error = "No Server Assigned";
        }

        return array(
            'pagetitle' => 'Manage Server',
            'templatefile' => 'tab_overview',
            'requirelogin' => true,
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'error' => $error,
                'serverDetail' => $serverDetail,
                'hasPassword' => isset($hasPassword) ? $hasPassword : false,
                'ipAddressList' => $ipAddressList
            ),
        );
    }

    public function manageos($vars)
    {
        // Get common module parameters
        $modulelink = $vars['modulelink'];

        $error = '';
        $serviceId = $vars['sid'];
        $isInstalling = false;
        $installationStatus = '';
        $serverDetail = [];
        $ipAddressList = [];
        $compitableOS = [];

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        //get server details
        $getServerResp = $apiObj->getServerDetails($order->rsServerId);

        if($getServerResp['success'] == true){
            $serverDetail = $getServerResp['data']['server'];
            $ipAddressList = $getServerResp['data']['ipAddressList'];
        }
        else{
            $error = $getServerResp['errors'][0];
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

        //check installation status
        $installStatusResp = $apiObj->GetOSInstallStatus($order->rsServerId);

        if($installStatusResp['success'] == true){
            $isInstalling = true;
            $installationStatus = $installStatusResp['data'];
        }

        if(!$isInstalling){
            //get OS list
            $getOSResp = $apiObj->GetCompatibleOS($order->rsServerId);

            if($getOSResp['success'] == true){
                $compitableOS = $getOSResp['data'];
            }
            else{
                $error = $getOSResp['errors'][0];
            }
        }


        return array(
            'pagetitle' => 'Install/Re-Install Operating System',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=manageos&sid='.$vars['sid'] => 'Manage OS',
            ),
            'templatefile' => 'manageos',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'error' => $error,
                'isInstalling' => $isInstalling,
                'installationStatus' => $installationStatus,
                'serverDetail' => $serverDetail,
                'ipAddressData' => $ipAddressData,
                'ipAddressDataJson' => json_encode($ipAddressData),
                'compitableOS' => $compitableOS
            ),
        );
    }

    public function managekvm($vars)
    {

        // Get common module parameters
        $modulelink = $vars['modulelink'];

        $error = '';
        $serviceId = $vars['sid'];

        $kvmDetails = [];
        $IPMISessions = [];
        $yourIP = (!empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : $_SERVER['REMOTE_HOST']);
        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId', 'rsServerName')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        //get KVM Details
        $getKVMResp = $apiObj->getKVMDetails($order->rsServerId);

        if($getKVMResp['success'] == true){
            $kvmDetails = $getKVMResp['data'];
            $hasKvmPassword = !empty($kvmDetails['kvM_Password']);
            unset($kvmDetails['kvM_Password']);

            //get IPMI Sessions
            $getIPMISessionResp = $apiObj->GetIPMISessions($order->rsServerId);

            if($getIPMISessionResp['success'] == true){
                $IPMISessions = $getIPMISessionResp['data'];
            }
            else{
               $error = $getIPMISessionResp['errors'][0];
            }

        }
        else{
            $error = $getKVMResp['errors'][0];
        }

        return array(
            'pagetitle' => 'Manage KVM',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=managekvm&sid='.$vars['sid'] => 'Manage KVM',
            ),
            'templatefile' => 'managekvm',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'error' => $error,
                'serverName' => $order->rsServerName,
                'instantKvmUrl' => rs_instant_kvm_link('client', $serviceId),
                'yourIP' => $yourIP,
                'kvmDetails' => $kvmDetails,
                'hasKvmPassword' => isset($hasKvmPassword) ? $hasKvmPassword : false,
                'IPMISessions' => $IPMISessions
            ),
        );
    }

    /**
     * Manage KVM action.
     *
     * @param array $vars Module configuration parameters
     *
     * @return array
     */
    public function bwstats($vars)
    {
        // Get common module parameters
        $modulelink = $vars['modulelink'];

        $period = (isset($_GET['period']) ? $_GET['period'] : 'hour');
        $timezone = (isset($_GET['tz']) ? $_GET['tz'] : '46');

        $timezones = rsgetTimeZoneList();

        $timezoneOffset = 'UTC';
        if(isset($timezones[$timezone])){
            $timezoneOffset = $timezones[$timezone]['utc'];
        }

        $periods = ['hour' => 'Last Hour', 'day' => 'Last Day', 'month' => 'Last Month', 'year' => 'Last Year'];
        $periodDateFormats = [
           'hour' => 'H:i:s', 'day' => 'H:i:s', 'month' => 'Y-m-d', 'year' => 'Y-m-d'
        ];

        $error = '';
        $serviceId = $vars['sid'];

        $chartTitle = '';
        $chartData = [];


        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId', 'rsServerName')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        //30-day totals shown below the chart (used by the template)
        $bandwidthUsed = null;
        $bandwidthAllowed = null;
        $detailResp = $apiObj->getServerDetails($order->rsServerId);
        if($detailResp['success'] == true){
            $bandwidthUsed = $detailResp['data']['server']['bandwidthUsed'];
            $bandwidthAllowed = $detailResp['data']['server']['bandwidthAllowed'];
        }

        //get Bandwith Graph
        $getBandwidthResp = $apiObj->GetBandwidthGraph($order->rsServerId, $period, $timezoneOffset);

        /*echo "<pre>";
        print_r($getBandwidthResp);
        die();*/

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
            $error = $getBandwidthResp['errors'][0];
        }

        return array(
            'pagetitle' => 'Bandwidth Stats',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=bwstats&sid='.$vars['sid'] => 'Bandwidth Stats',
            ),
            'templatefile' => 'bwstats',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'pagelink' => $modulelink.'&sid='.$vars['sid'].'&action=bwstats',
                'sid' => $vars['sid'],
                'period' => $period,
                'periods' => $periods,
                'timezone' => $timezone,
                'timezones' => $timezones,
                'error' => $error,
                'serverName' => $order->rsServerName,
                'chartTitle' => $chartTitle,
                'chartData' => json_encode($chartData),
                'bandwidthUsed' => $bandwidthUsed,
                'bandwidthAllowed' => $bandwidthAllowed,
            ),
        );
    }

    /**
     * Backup Storage action.
     *
     * @param array $vars Module configuration parameters
     *
     * @return array
     */
    public function backupstorage($vars)
    {

        // Get common module parameters
        $modulelink = $vars['modulelink'];

        $error = '';
        $serviceId = $vars['sid'];

        $backupStorageDetails = [];

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId', 'rsServerName')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        //get KVM Details
        $getBackupStorageResp = $apiObj->GetCustomerBackupStorage($order->rsServerId);

        if($getBackupStorageResp['success'] == true){
            if(!empty($getBackupStorageResp['data']) && isset($getBackupStorageResp['data'][0]['backupSpaceId'])){
                $backupSpaceId = $getBackupStorageResp['data'][0]['backupSpaceId'];

                /*Get backup storage details*/
                $getBackupStorageDetailsResp = $apiObj->GetBackupStorageDetails($backupSpaceId);
                if($getBackupStorageDetailsResp['success'] == true){

                    $backupStorageDetails = $getBackupStorageDetailsResp['data'];

                }
                else{
                    $error = $getBackupStorageDetailsResp['errors'][0];
                }
            }
            else{
                $error = "No Backup storage found";
            }

        }
        else{
            $error = $getBackupStorageResp['errors'][0];
        }

        return array(
            'pagetitle' => 'Manage Backup Storage',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=backupstorage&sid='.$vars['sid'] => 'Backup Storage',
            ),
            'templatefile' => 'backupstorage',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'error' => $error,
                'serverName' => $order->rsServerName,
                'backupStorage' => $backupStorageDetails
            ),
        );
    }

    /**
     * Manage OS action.
     *
     * @param array $vars Module configuration parameters
     *
     * @return array
     */
    public function reversedns($vars)
    {
        // Get common module parameters
        $modulelink = $vars['modulelink'];

        $error = '';
        $serviceId = $vars['sid'];
        $requestedIpAddressId = isset($_GET['ipid']) ? (int)$_GET['ipid'] : 0;
        $ipAddressId = 0;
        $serverDetail = [];
        $ipAddressList = [];
        $rDNSIPs = [];


        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        //get server details
        $getServerResp = $apiObj->getServerDetails($order->rsServerId);

        if($getServerResp['success'] == true){
            $serverDetail = $getServerResp['data']['server'];
            $ipAddressList = $getServerResp['data']['ipAddressList'];

            if(empty($ipAddressList)){
                $error = "No IP addresses are assigned to this server.";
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
                        $error = "The requested IP block is not assigned to this server.";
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
                        $error = "No IP addresses are available for reverse DNS on this IP block.";
                    }
                }
            }
        }
        else{
            $error = $getServerResp['errors'][0];
        }

        return array(
            'pagetitle' => 'Reverse DNS',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=reversedns&sid='.$vars['sid'] => 'Reverse DNS',
            ),
            'templatefile' => 'reversedns',
            'requirelogin' => true, // Set true to restrict access to authenticated client users
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'ipAddressId' => $ipAddressId,
                'ipAddressList' => $ipAddressList,
                'error' => $error,
                'serverDetail' => $serverDetail,
                'rDNSIPs' => $rDNSIPs
            ),
        );
    }

    public function ddosprofile($vars)
    {
        $modulelink = $vars['modulelink'];
        $serviceId = $vars['sid'];
        $errors = [];
        $serverDetail = [];
        $ipAddressList = [];
        $serverProfiles = [];
        $allowFlowspec = true;
        $featureUnavailable = false;

        $order = Capsule::table("mod_reliablesite_orders")
            ->select('rsServerId')
            ->where('hostingId', $serviceId)
            ->first();

        $apiObj = rs_getAPIObj();

        $getServerResp = $apiObj->getServerDetails($order->rsServerId);
        if($getServerResp['success'] == true){
            $serverDetail = $getServerResp['data']['server'];
            $ipAddressList = $getServerResp['data']['ipAddressList'];
        }
        else{
            $errors = $getServerResp['errors'];
        }

        $profiles = [];
        $data = [];
        if(empty($errors)){
            $profilesResp = $apiObj->getDDoSProfiles();
            if($profilesResp['success'] == true){
                $data = $profilesResp['data'];
                if(isset($data['profiles']) && is_array($data['profiles'])){
                    $profiles = $data['profiles'];
                }
            }
            else{
                $allowFlowspec = false;
                $httpCode = isset($profilesResp['httpCode']) ? (int)$profilesResp['httpCode'] : 0;
                //DDoS Profiles requires AllowFlowspecProfiles = true on the account.
                if($httpCode === 0){
                    //transient network/timeout error — not a feature conclusion
                    $errors = $profilesResp['errors'];
                }
                elseif($httpCode === 401){
                    $errors[] = "Could not authenticate with the ReliableSite API. Please try again later.";
                }
                else{
                    $featureUnavailable = true;
                    $errors[] = "DDoS Profiles are not enabled on this account.";
                }
            }
        }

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

        //profile list as a JS-ready array for client-side location filtering
        $profilesJson = json_encode(array_map(function($p){
            return [
                'value' => (int)$p['dataSourceId'].':'.(int)$p['profileId'],
                'label' => $p['name'].($p['dataCenterName'] ? ' ('.$p['dataCenterName'].')' : ''),
                'dc' => (string)$p['dataCenterName'],
            ];
        }, $serverProfiles));

        return array(
            'pagetitle' => 'DDoS Profile',
            'breadcrumb' => array(
                'clientarea.php?action=productdetails&id='.$vars['sid'] => 'Product Details',
                'index.php?m=rspanel&sid='.$vars['sid'] => 'Manage Server',
                'index.php?m=rspanel&action=ddosprofile&sid='.$vars['sid'] => 'DDoS Profile',
            ),
            'templatefile' => 'ddosprofile',
            'requirelogin' => true,
            'vars' => array(
                'modulelink' => $modulelink,
                'sid' => $vars['sid'],
                'errors' => $errors,
                'allowFlowspec' => $allowFlowspec,
                'featureUnavailable' => $featureUnavailable,
                'serverDetail' => $serverDetail,
                'ipAddressList' => $ipAddressList,
                'serverProfiles' => $serverProfiles,
                'assignableBlocks' => $assignableBlocks,
                'profilesJson' => $profilesJson,
            ),
        );
    }

    public function noaccess($vars)
    {
        return array(
            'pagetitle' => 'No Access',
            'breadcrumb' => array(
                'index.php?m=rspanel' => 'No Access'
            ),
            'templatefile' => 'noaccess',
            'requirelogin' => false, // Set true to restrict access to authenticated client users
            'vars' => array(),
        );
    }
}
