<?php
// Local-only synthetic view harness. Never boots WHMCS or contacts ReliableSite.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
    http_response_code(404); exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (in_array($path, ['/templates/css/instant-kvm.css','/templates/js/instant-kvm.js'], true)) return false;
if ($path !== '/fixture') { http_response_code(404); exit; }
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(502);
    header('Content-Type: application/json');
    echo json_encode(['error'=>'Synthetic provider failure. Wait before requesting a fresh launch.']); exit;
}
define('WHMCS', true);
$error = isset($_GET['unavailable']) ? 'Instant KVM is unavailable for this server.' : '';
$available = !$error;
$csrf = 'SYNTHETIC-NONCREDENTIAL';
$config = ['origins'=>['https://kvmproxy-ny1.reliablesite.net']];
require __DIR__.'/../templates/instant-kvm.php';
