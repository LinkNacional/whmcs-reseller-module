# v6.10

Changes since v6.8 (including the v6.9 admin updates):

- Added an Overview checklist showing API-key presence, catalog setup, imported-product count, and the latest sync result.
- Added a guided catalog setup outline and clarified product-exclusion controls.
- Added a reserved Module upgrades panel. Upgrade detection and changelog retrieval are not implemented yet.
- Clarified wording and actions across catalog settings, manual sync, sync logs, users, servers, and pending orders.
- Made sync log details toggle between Show and Hide, and corrected the WHMCS service identifier label.
- Added a GitHub Actions release step to publish a version manifest JSON containing the latest version and these changelog entries to the configured external server over SSH. Older release runs cannot replace a newer manifest.

Automated inventory sync still requires a separately installed server cron job; a saved schedule in the addon does not install one.