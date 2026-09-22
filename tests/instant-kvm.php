<?php
// All inputs and provider responses here are synthetic, never live results.
$tests = 0;
function ok($value, $label) { global $tests; ++$tests; if (!$value) { throw new Exception('FAIL: '.$label); } }
function rejects($fn, $label) { try { $fn(); } catch (RuntimeException $e) { ok(true, $label); return; } ok(false, $label); }
$file = __DIR__.'/../lib/InstantKvm.php';
ok(is_file($file), 'Instant KVM policy exists');
require $file;
use WHMCS\Module\Addon\rspanel\InstantKvm;
ok(InstantKvm::serverId('2147483647') === 2147483647, 'maximum int32');
foreach ([0, -1, '2147483648', '1e2', '01', ' 1', '1/2', [], true] as $id) {
    rejects(function () use ($id) { InstantKvm::serverId($id); }, 'invalid server id');
}
ok(InstantKvm::sourceIp(['REMOTE_ADDR'=>'2001:db8::1','HTTP_X_FORWARDED_FOR'=>'192.0.2.1'], []) === '2001:db8::1', 'untrusted forwarding ignored');
ok(InstantKvm::sourceIp(['REMOTE_ADDR'=>'192.0.2.2','HTTP_X_FORWARDED_FOR'=>'2001:0DB8::1'], ['192.0.2.2']) === '2001:0DB8::1', 'literal preserved');
foreach (['1.2.3.4, 5.6.7.8','example.com','192.0.2.1:443','192.0.2.0/24',' 192.0.2.1','[::1]',''] as $ip) {
    rejects(function () use ($ip) { InstantKvm::sourceIp(['REMOTE_ADDR'=>'192.0.2.2','HTTP_X_FORWARDED_FOR'=>$ip], ['192.0.2.2']); }, 'invalid forwarded literal');
}
$origin = 'https://kvmproxy-ny1.reliablesite.net';
$url = $origin.'/embed/v1/kvm.js?token=SYNTHETIC%2Btoken&x=1';
ok(InstantKvm::javascriptUrl($url, [$origin]) === $url, 'URL byte preserved');
foreach (['http://kvmproxy-ny1.reliablesite.net/x', $origin.'.evil/x', 'https://user@kvmproxy-ny1.reliablesite.net/x', $origin.':444/x', $origin.'/x#fragment', $origin."/x\n", 'javascript:alert(1)', '//kvmproxy-ny1.reliablesite.net/x'] as $bad) {
    rejects(function () use ($bad, $origin) { InstantKvm::javascriptUrl($bad, [$origin]); }, 'unapproved URL');
}
$calls = [];
$transport = function ($path, $method, $token) use (&$calls, $url) {
    $calls[] = [$path, $method, $token];
    if (strpos($path, 'Login/Token') === 0) return [200, 'application/json', json_encode(['status'=>true,'message'=>'SYNTHETIC-JWT','tokenExpirationTimestamp'=>'2099-01-01T00:00:00Z'])];
    if ($method === 'GET') return [200, 'application/json', json_encode(['status'=>true,'data'=>['server'=>['serverId'=>123,'status'=>'Active','instantKvmAvailable'=>true]]])];
    return [200, 'application/json; charset=utf-8', json_encode(['status'=>true,'data'=>['JavascriptUrl'=>$url]])];
};
$api = new InstantKvm('SYNTHETIC-KEY', [$origin], $transport);
ok($api->launch(123, '2001:0DB8::1') === $url, 'launch response');
ok(count($calls) === 3 && $calls[2][0] === 'Server/123/LaunchInstantKVM?sourceIP=2001%3A0DB8%3A%3A1' && $calls[2][1] === 'POST', 'one bodyless launch after eligibility');
foreach ([[400,'application/problem+json','{}'], [401,'application/json','{}'], [409,'application/json','{}'], [502,'text/html','SECRET'], [200,'text/html','SECRET'], [200,'application/json','{"status":false,"message":"SECRET"}'], [200,'application/json','{"status":true,"data":{"javascriptUrl":"SECRET"}}']] as $failure) {
    $n = 0;
    $badApi = new InstantKvm('SYNTHETIC', [$origin], function ($path, $method, $token) use ($transport, $failure, &$n) {
        if (strpos($path, 'LaunchInstantKVM') !== false) { ++$n; return $failure; }
        return $transport($path, $method, $token);
    });
    try { $badApi->launch(123, '192.0.2.1'); ok(false, 'reject failure'); }
    catch (RuntimeException $e) { ok(strpos($e->getMessage(), 'SECRET') === false, 'redacted failure'); }
    ok($n === 1, 'no blind launch retries');
}
foreach (['Suspended', 'Cancelled', '', null] as $status) {
    $n = 0;
    $badApi = new InstantKvm('SYNTHETIC', [$origin], function ($path, $method, $token) use ($transport, $status, &$n) {
        if ($method === 'GET') return [200,'application/json',json_encode(['status'=>true,'data'=>['server'=>['serverId'=>123,'status'=>$status,'instantKvmAvailable'=>true]]])];
        if (strpos($path, 'LaunchInstantKVM') !== false) ++$n;
        return $transport($path,$method,$token);
    });
    rejects(function () use ($badApi) { $badApi->launch(123,'192.0.2.1'); }, 'inactive rejected');
    ok($n === 0, 'inactive never launched');
}
ok(InstantKvm::csrfValid('POST', 'synthetic-csrf', 'synthetic-csrf'), 'valid CSRF');
foreach ([['GET','x','x'],['POST','',''],['POST','x','y'],['POST',[], 'x']] as $args) ok(!InstantKvm::csrfValid(...$args), 'CSRF rejection');
$dir = sys_get_temp_dir().'/rspanel-kvm-test-'.bin2hex(random_bytes(6));
for ($i=0;$i<3;$i++) InstantKvm::rateLimit($dir,'client:123',100);
rejects(function () use ($dir) { InstantKvm::rateLimit($dir,'client:123',101); }, 'principal rate limit');
InstantKvm::rateLimit($dir,'client:123',161);
foreach (glob($dir.'/*') as $f) unlink($f); rmdir($dir);
$actor = ['id'=>7, 'clientId'=>22];
$mapping = ['serverId'=>'123','clientId'=>22,'status'=>'Active','addonStatus'=>null];
ok(InstantKvm::authorize('client', $actor, $mapping, []) === 123, 'active owned server');
foreach ([['id'=>0,'clientId'=>22], ['id'=>7,'clientId'=>23]] as $bad) rejects(function () use ($bad,$mapping) { InstantKvm::authorize('client',$bad,$mapping,[]); }, 'auth and ownership');
foreach (['Suspended','Terminated'] as $state) { $bad = $mapping; $bad['status']=$state; rejects(function () use ($actor,$bad) { InstantKvm::authorize('client',$actor,$bad,[]); }, 'inactive billing service'); }
$admin = ['id'=>8,'roleId'=>4,'disabled'=>false];
ok(InstantKvm::authorize('admin',$admin,['serverId'=>123],['4']) === 123, 'allowed admin role');
rejects(function () use ($admin) { InstantKvm::authorize('admin',$admin,['serverId'=>123],['40']); }, 'exact role permission');
$admin['disabled']=true;
rejects(function () use ($admin) { InstantKvm::authorize('admin',$admin,['serverId'=>123],['4']); }, 'disabled admin');
ok(is_file(__DIR__.'/../lib/instant_kvm.php'), 'WHMCS adapter exists');
ok(is_file(__DIR__.'/../instant-kvm.php'), 'dedicated authenticated endpoint exists');
ok(is_file(__DIR__.'/../templates/instant-kvm.php'), 'dedicated view exists');
$js = @file_get_contents(__DIR__.'/../templates/js/instant-kvm.js');
ok(is_string($js) && strpos($js, "script.dataset.target = 'instant-kvm'") !== false && strpos($js, "script.referrerPolicy = 'no-referrer'") !== false, 'widget mounting contract');
foreach (['lib/Client/Controller.php','lib/Admin/Controller.php'] as $controller) {
    ok(strpos(file_get_contents(__DIR__.'/../'.$controller), 'rs_instant_kvm_link') !== false, 'KVM entry point: '.$controller);
}
foreach ([false, 1, 'true', null] as $capability) {
    $launches = 0;
    $badApi = new InstantKvm('SYNTHETIC', [$origin], function ($path, $method, $token) use ($transport, $capability, &$launches) {
        if ($method === 'GET') return [200,'application/json',json_encode(['status'=>true,'data'=>['server'=>['serverId'=>123,'status'=>'Active','instantKvmAvailable'=>$capability]]])];
        if (strpos($path,'LaunchInstantKVM') !== false) ++$launches;
        return $transport($path,$method,$token);
    });
    rejects(function () use ($badApi) { $badApi->launch(123,'192.0.2.1'); }, 'strict capability');
    ok($launches === 0, 'ineligible never launched');
}
$badApi = new InstantKvm('SYNTHETIC', [$origin], function ($path,$method,$token) use ($transport) {
    if ($method === 'GET') return [200,'application/json',json_encode(['status'=>true,'data'=>['server'=>['serverId'=>124,'status'=>'Active','instantKvmAvailable'=>true]]])];
    return $transport($path,$method,$token);
});
rejects(function () use ($badApi) { $badApi->launch(123,'192.0.2.1'); }, 'provider mismatched server');
$badApi = new InstantKvm('SYNTHETIC', [$origin], function () { return [200,'application/json','{"status":true,"message":"SYNTHETIC","tokenExpirationTimestamp":"2000-01-01T00:00:00Z"}']; });
rejects(function () use ($badApi) { $badApi->launch(123,'192.0.2.1'); }, 'expired JWT rejected');
$bad = $mapping; $bad['addonStatus'] = 'Suspended';
rejects(function () use ($actor,$bad) { InstantKvm::authorize('client',$actor,$bad,[]); }, 'inactive addon');
rejects(function () use ($origin) { InstantKvm::javascriptUrl($origin.'\\\\@evil.example/x',[$origin]); }, 'backslash rejected');
$endpoint = file_get_contents(__DIR__.'/../instant-kvm.php');
ok(strpos($endpoint, "header('Cache-Control: no-store") !== false && strpos($endpoint, "header('Referrer-Policy: no-referrer')") !== false, 'sensitive response headers');
echo "PASS $tests assertions\n";
