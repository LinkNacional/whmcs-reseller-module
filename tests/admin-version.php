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
checkVersion(strpos($html, '<a href="#rsChangelogModal"') !== false && strpos($html, 'View changelog &rarr;</a>') !== false, 'text-arrow link opens modal');
checkVersion(strpos($html, '<button') === false, 'card does not use a button');
checkVersion(strpos($html, '<li>') === false, 'changelog is not expanded in card');
$modal = VersionFeed::renderModal($parsed);
checkVersion(strpos($modal, '&lt;script&gt;') !== false && strpos($modal, '<script>') === false, 'remote changes escaped in modal');
checkVersion(strpos($modal, '<li>Other change</li>') !== false, 'changes listed in modal');
checkVersion(strpos($modal, 'Latest changelog') !== false && strpos($modal, 'data-dismiss="modal"') !== false, 'modal has title and close action');
foreach (['{"version":"6.11","changes":"wrong"}', '{"version":"bad","changes":["One"]}', '{"version":"6.11","changes":[]}', '{"version":"6.11","changes":["One",42]}', 'not json'] as $bad) {
    try { VersionFeed::parse($bad); checkVersion(false, 'invalid feed rejected'); }
    catch (InvalidArgumentException $e) { checkVersion(true, 'invalid feed rejected'); }
}
checkVersion(strpos(VersionFeed::render('6.10', null), 'unavailable') !== false, 'feed failure explained');
checkVersion(VersionFeed::renderModal(null) === '', 'no empty modal when feed fails');
print "admin version feed: 17 assertions passed\n";
