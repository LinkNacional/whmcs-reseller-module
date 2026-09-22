<?php
// Dedicated module entry point: no WHMCS chrome, analytics or legacy API helper.
require_once dirname(__DIR__, 3).'/init.php';
require_once __DIR__.'/lib/instant_kvm.php';
use WHMCS\Module\Addon\rspanel\InstantKvm;
use WHMCS\Module\Addon\rspanel\InstantKvmException;

header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$error = '';
$available = false;
$csrf = '';
$config = ['origins'=>[]];
try {
    if (!in_array($method, ['GET','POST'], true)) throw new InstantKvmException('Method not allowed.', 405);
    $mode = $_GET['mode'] ?? '';
    list($serverId, $principal) = rs_instant_kvm_context($mode, $_GET['id'] ?? null);
    $config = rs_instant_kvm_config();
    if ($method === 'POST') {
        if (!InstantKvm::csrfValid($method, $_POST['csrf'] ?? null, $_SESSION['rsInstantKvmCsrf'] ?? null)) {
            throw new InstantKvmException('Session verification failed. Reopen the console page.', 403);
        }
        InstantKvm::rateLimit($config['rateDirectory'], $principal);
        $ip = InstantKvm::sourceIp($_SERVER, $config['trustedProxies']);
        $url = rs_instant_kvm_api($config)->launch($serverId, $ip);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['JavascriptUrl'=>$url], JSON_UNESCAPED_SLASHES);
        exit;
    }
    // GET never launches. Provider availability is rechecked immediately before POST launch.
    $available = rs_instant_kvm_api($config)->eligible($serverId);
    if (!$available) throw new InstantKvmException('Instant KVM is unavailable for this server.', 409);
    if (empty($_SESSION['rsInstantKvmCsrf'])) $_SESSION['rsInstantKvmCsrf'] = bin2hex(random_bytes(32));
    $csrf = $_SESSION['rsInstantKvmCsrf'];
} catch (\Throwable $e) {
    $code = (int)$e->getCode();
    $known = $e instanceof InstantKvmException && in_array($code, [400,401,403,405,409,429,502,503], true);
    http_response_code($known ? $code : 503);
    $error = $known ? $e->getMessage() : 'Instant KVM is currently unavailable. Contact support.';
    if ($code === 429) header('Retry-After: 60');
    if ($method === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>$error]);
        exit;
    }
}
header('Content-Type: text/html; charset=utf-8');
require __DIR__.'/templates/instant-kvm.php';
