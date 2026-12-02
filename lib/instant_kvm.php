<?php
use WHMCS\Database\Capsule;
use WHMCS\Module\Addon\rspanel\InstantKvm;
use WHMCS\Module\Addon\rspanel\InstantKvmException;
require_once __DIR__.'/InstantKvm.php';

function rs_instant_kvm_config()
{
    $config = [
        // Known console proxies. kvmproxy-<dc>.reliablesite.net is also accepted.
        'origins'=>['https://kvmproxy-ny1.reliablesite.net','https://kvmproxy-mi1.reliablesite.net'],
        'trustedProxies'=>[],
        'rateDirectory'=>sys_get_temp_dir().'/rspanel-instant-kvm-'.hash('sha256', __DIR__),
    ];
    $file = dirname(__DIR__).'/instant-kvm.config.php';
    if (is_file($file)) $config = array_replace($config, require $file);
    foreach ($config['origins'] as $origin) {
        if (!is_string($origin) || !preg_match('~^https://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::[1-9][0-9]{0,4})?$~D', $origin)) {
            throw new InstantKvmException('Invalid Instant KVM origin configuration.', 503);
        }
        InstantKvm::javascriptUrl($origin.'/', [$origin]);
    }
    foreach ($config['trustedProxies'] as $ip) InstantKvm::sourceIp(['REMOTE_ADDR'=>$ip], []);
    return $config;
}

/** Re-resolve identity and assignment on every GET and POST. No request-supplied client/server mapping. */
function rs_instant_kvm_context($mode, $id)
{
    $id = InstantKvm::serverId($id);
    $current = new \WHMCS\Authentication\CurrentUser();
    if ($mode === 'admin') {
        $admin = $current->admin();
        $actor = ['id'=>$admin ? $admin->id : 0, 'roleId'=>$admin ? $admin->roleid : 0,
            'disabled'=>$admin ? (bool)$admin->disabled : true];
        $roles = explode(',', (string)Capsule::table('tbladdonmodules')->where('module','rspanel')->where('setting','access')->value('value'));
        $serverId = InstantKvm::authorize($mode, $actor, ['serverId'=>$id], $roles);
        return [$serverId, 'admin:'.$actor['id']];
    }
    if ($mode !== 'client') throw new InstantKvmException('Invalid console context.', 400);
    $user = $current->user();
    $client = $current->client();
    if (!$user || !$client) throw new InstantKvmException('Sign in to access this console.', 401);
    if (!$user->isOwner($client)) {
        $membership = $user->clientsRelationPivot()->where('client_id', $client->id)->first();
        if (!$membership || !$membership->getPermissions()->hasPermission('manageproducts')) {
            throw new InstantKvmException('You need Manage Products permission to use this console.', 403);
        }
    }
    $order = Capsule::table('mod_reliablesite_orders as o')
        ->join('tblhosting as h','h.id','=','o.hostingId')
        ->where('o.hostingId',$id)->where('h.userid',$client->id)
        ->first(['o.rsServerId','o.addonId','h.userid','h.domainstatus']);
    if (!$order) throw new InstantKvmException('You cannot access this service.', 403);
    $mapping = ['serverId'=>$order->rsServerId,'clientId'=>$order->userid,'status'=>$order->domainstatus];
    if ($order->addonId) {
        $mapping['addonStatus'] = Capsule::table('tblhostingaddons')->where('id',$order->addonId)
            ->where('hostingid',$id)->value('status') ?: 'Missing';
    }
    $serverId = InstantKvm::authorize($mode, ['id'=>$user->id,'clientId'=>$client->id], $mapping, []);
    return [$serverId, 'client:'.$client->id];
}

function rs_instant_kvm_api(array $config)
{
    $key = Capsule::table('tbladdonmodules')->where('module','rspanel')->where('setting','apiKey')->value('value');
    return new InstantKvm($key, $config['origins']);
}

/** The legacy KVM screen remains separate. Never expose raw provider errors there. */
function rs_instant_kvm_link($mode, $id)
{
    try {
        list($serverId) = rs_instant_kvm_context($mode, $id);
        if (!rs_instant_kvm_api(rs_instant_kvm_config())->eligible($serverId)) return '';
        $base = rtrim((string)Capsule::table('tblconfiguration')->where('setting','SystemURL')->value('value'), '/');
        return $base.'/modules/addons/rspanel/instant-kvm.php?'.http_build_query(['mode'=>$mode,'id'=>$id]);
    } catch (\Throwable $e) {
        return ''; // Fail closed; never log API credentials, provider responses or exception traces.
    }
}
