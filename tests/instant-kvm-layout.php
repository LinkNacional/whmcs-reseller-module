<?php
// Synthetic rendering only: no WHMCS bootstrap or provider calls.
define('WHMCS', true);
function renderConsole($error = '') {
    $available = !$error;
    $csrf = 'SYNTHETIC-NONCREDENTIAL';
    $config = ['origins' => ['https://kvmproxy-ny1.reliablesite.net']];
    ob_start();
    require __DIR__.'/../templates/instant-kvm.php';
    return ob_get_clean();
}
function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$html = renderConsole();
check(strpos($html, '<header>') === false, 'No decorative header above console');
check(strpos($html, 'Launch Instant KVM') === false, 'No redundant launch action');
check((bool)preg_match('/<button[^>]*hidden[^>]*>Request a fresh launch<\/button>/', $html), 'Retry hidden until failure');
check(strpos($html, 'role="status"') !== false, 'Accessible loading status');
check(strpos($html, '<noscript>') !== false, 'Explain required JavaScript');
check(strpos($html, 'name="csrf" value="SYNTHETIC-NONCREDENTIAL"') !== false, 'CSRF preserved');
$error = renderConsole('Unavailable <test>');
check(strpos($error, 'id="console-launch"') === false, 'Unavailable page cannot launch');
check(strpos($error, 'Unavailable &lt;test&gt;') !== false, 'Error remains escaped');
echo "PASS 8 console layout assertions (synthetic)\n";
