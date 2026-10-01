# v6.11

Changes since v6.8 (including the v6.9 admin updates):

- Added an Overview checklist showing API-key presence, catalog setup, imported-product count, and the latest sync result.
- Added a guided catalog setup outline and clarified product-exclusion controls.
- Added a Module upgrades panel that detects newer versions and displays the latest changelog from the published version feed.
- Clarified wording and actions across catalog settings, manual sync, sync logs, users, servers, and pending orders.
- Made sync log details toggle between Show and Hide, and corrected the WHMCS service identifier label.
- Added a Catalog health indicator for recurring syncs after four consecutive successful scheduled intervals. This suggests automation is active but does not prove the cron job is installed.

Automated inventory sync still requires a separately installed server cron job; a saved schedule in the addon does not install one.