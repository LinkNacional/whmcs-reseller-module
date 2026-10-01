<?php
require __DIR__ . '/../lib/Admin/VersionFeed.php';
use WHMCS\Module\Addon\rspanel\Admin\VersionFeed;
function checkVersion($condition, $label) { if (!$condition) throw new RuntimeException($label); }
$feed = json_encode(['version' => '6.11', 'changes' => ['Improved <script>alert(1)</script>', 'Other change']]);
$parsed = VersionFeed::parse($feed);
checkVersion($parsed['version'] === '6.11' && count($parsed['changes']) === 2, 'valid feed parsed');
checkVersion(VersionFeed::status('6.10', $parsed) === 'update', 'newer published version');
checkVersion(VersionFeed::status('6.11', $parsed) === 'current', 'same version');
checkVersion(VersionFeed::status('6.12', $parsed) === 'ahead', 'installed version newer than feed');
$html = VersionFeed::render('6.10', $parsed);
checkVersion(strpos($html, '6.10') !== false && strpos($html, '6.11') !== false, 'installed and published versions visible');
checkVersion(strpos($html, '&lt;script&gt;') !== false && strpos($html, '<script>') === false, 'remote changes escaped');
checkVersion(strpos($html, '<li>Other change</li>') !== false, 'changes listed');
foreach (['{"version":"6.11","changes":"wrong"}', '{"version":"bad","changes":["One"]}', '{"version":"6.11","changes":[]}', '{"version":"6.11","changes":["One",42]}', 'not json'] as $bad) {
    try { VersionFeed::parse($bad); checkVersion(false, 'invalid feed rejected'); }
    catch (InvalidArgumentException $e) { checkVersion(true, 'invalid feed rejected'); }
}
checkVersion(strpos(VersionFeed::render('6.10', null), 'unavailable') !== false, 'feed failure explained');
print "admin version feed: 12 assertions passed\n";
