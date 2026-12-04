<?php
use WHMCS\Database\Capsule;

require_once __DIR__ . '/lib/helper.php';

// Load the reseller-panel CSS/JS once, only on the module's client-area pages.
add_hook('ClientAreaHeadOutput', 1, function($vars) {
    if (!isset($_GET['m']) || $_GET['m'] !== 'rspanel') {
        return '';
    }

    $base = 'modules/addons/rspanel/templates';
    $cssVer = @filemtime(__DIR__ . '/templates/css/rspanel.css') ?: 1;
    $jsVer = @filemtime(__DIR__ . '/templates/js/rspanel.js') ?: 1;

    return '<link rel="stylesheet" type="text/css" href="' . $base . '/css/rspanel.css?v=' . $cssVer . '">'
         . '<script src="' . $base . '/js/rspanel.js?v=' . $jsVer . '"></script>';
});

add_hook('ClientAreaPageCart', 1, function($vars) {
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';

    if (strpos($requestUri, '/store/servidor-dedicado') === false) {
        return [];
    }

    $groupId = (int) rsGetSettings('import_package_group');
    if ($groupId <= 0) {
        return [];
    }

    $stockMap = [];

    $rows = Capsule::table('tblproducts')
        ->join('mod_reliablesite_sync', 'mod_reliablesite_sync.product_id', '=', 'tblproducts.id')
        ->where('tblproducts.gid', $groupId)
        ->get(['tblproducts.id', 'tblproducts.qty']);

    foreach ($rows as $row) {
        $stockMap[(int) $row->id] = max(0, (int) $row->qty);
    }

    return [
        'rsDedicatedStoreEnabled' => true,
        'rsDedicatedStockMap' => $stockMap,
    ];
});

add_hook('ClientAreaProductDetailsOutput', 1, function($service) {
    if (!is_null($service)) {

        $hostingId = $service['service']->id;
        $serviceStatus = $service['service']->domainstatus;

        if(strtolower($serviceStatus) == 'active'){
            $order = Capsule::table("mod_reliablesite_orders")
                        ->select('id','rsServerId')
                        ->where('hostingId', $hostingId)
                        ->first();

            if($order && !empty($order->rsServerId)){
                $productName = htmlspecialchars($service['service']->product->name, ENT_QUOTES);
                $html = "<div class='card'>"
                        . "<div class='card-body extra-padding'>"
                        . "<div class='d-flex align-items-center justify-content-between flex-wrap'>"
                        . "<div><h4 class='mb-1'><i class='fas fa-server'></i> Manage Server</h4>"
                        . "<span class='text-muted'>{$productName}</span></div>"
                        . "<a class='btn btn-primary' href='index.php?m=rspanel&sid={$hostingId}'>"
                        . "<i class='fas fa-cog'></i> Manage Server</a>"
                        . "</div>"
                        . "</div></div>";

                return $html;
            }
        }
    }
    return '';
});

add_hook('AdminClientServicesTabFields', 1, function($vars) {

   global $CONFIG;

    $hostingId = $vars['id'];

    $service = \WHMCS\Service\Service::find($hostingId);

    if($service->getProvisioningModuleName() == 'autorelease'){

        $rsServerId = Capsule::table('mod_reliablesite_orders')
                ->where('hostingId', '=', $hostingId)
                ->value('rsServerId');

        if(!empty($rsServerId)){
            $manageUrl = 'addonmodules.php?module=rspanel&action=manageserver&rsid='.$rsServerId;
            $html .= '<a class="pl-2 btn btn-primary" href="'.$manageUrl.'">Manage Servers</a>';
        }
        else{
            $manageUrl = 'addonmodules.php?module=rspanel&action=servers';
            $html .= '<a class="ml-3 btn btn-primary" href="'.$manageUrl.'">Assign Server</a>';
        }

        return [
            'ReliableSite Server' => $html
        ];
    }
});

