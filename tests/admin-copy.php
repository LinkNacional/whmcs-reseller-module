<?php
// Source-level copy contract; live WHMCS rendering is checked separately.
$source = file_get_contents(__DIR__ . '/../lib/Admin/Controller.php');
function checkCopy($text, $label) { global $source; if (strpos($source, $text) === false) throw new RuntimeException($label); }
checkCopy('>Run product sync</h2>', 'manual sync title');
checkCopy('>Run sync</button>', 'manual sync action');
checkCopy('>Products / Settings</a>', 'consistent return link');
checkCopy('Catalog settings</h2>', 'catalog title');
checkCopy('Checked products are excluded from import', 'exclusion meaning');
checkCopy('>ReliableSite user</th>', 'linked user label');
checkCopy('>WHMCS client</th>', 'WHMCS client label');
checkCopy('>WHMCS service #</th>', 'service identifier label');
checkCopy('No services are awaiting server assignment.', 'accurate empty state');
checkCopy('WHMCS services without assigned servers appear below.', 'intro works for empty state');
checkCopy('>Place ReliableSite order</h4>', 'order modal consequence');
checkCopy('>Show details</button>', 'log detail control');
print "admin copy contract passed\n";
