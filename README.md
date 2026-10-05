# ReliableSite Dedicated Server Reseller for WHMCS

A WHMCS addon for importing ReliableSite dedicated-server products and managing reseller customers, servers, orders, and related operations from the WHMCS admin area.

> **Install the release ZIP, not the repository source ZIP.** The release contains the ready-to-upload `rspanel/` folder. Keep your API key private; do not put it in a public issue or screenshot.

## Getting started

You will need a WHMCS admin account with addon-module access, a ReliableSite API key from the dedicated-server management interface, and a way to add a server cron job (or a hosting control panel that can schedule one).

1. Open the [latest release](https://github.com/reliablesite/whmcs-reseller-module/releases/latest), download its `ReliableSite-WHMCS-Reseller-<version>.zip` asset, and extract it.
2. Upload the extracted **`rspanel/` folder** to `WHMCS_ROOT/modules/addons/`.
3. In WHMCS, go to **Configuration → System Settings → Addon Modules**. Activate **ReliableSite Dedicated Server Reseller**, open **Configure**, enter your ReliableSite API key, choose the administrator roles under **Access Control**, and save. The token fields are populated by the addon; you do not need to enter them manually.
4. Open **Addons → ReliableSite Dedicated Server Reseller → Overview** and follow the setup checklist.
5. Configure the catalog, run the first import, then install the separate scheduled sync described below.

[WHMCS's addon-module guide](https://docs.whmcs.com/8-13/addon-modules/addon-modules/) covers the general activation and access-control steps.

## Install the files in WHMCS

![Diagram showing the release rspanel folder copied into WHMCS_ROOT/modules/addons/](docs/images/install-path.svg)

The final entry point must be:

```text
WHMCS_ROOT/modules/addons/rspanel/rspanel.php
```

Avoid an extra nested directory such as `modules/addons/rspanel/rspanel/rspanel.php`. Installation only adds files under the WHMCS addon directory; it does not require editing WHMCS core files or themes.

## Set up your catalog

![Annotated WHMCS Overview showing the setup checklist and Products / Settings tab](docs/images/overview-guide.png)

*Example from an already configured installation; a new installation will show items that need attention.*

1. **Product group:** In **Products / Settings**, select an existing WHMCS product group. If you need one, use the **create one in WHMCS** link on that page and then return to select it.
2. **Pricing and currencies:** Set a server price adjustment, select the currencies you will sell in, and choose a configurable-options style. WHMCS must also have a **USD currency with a valid exchange rate**, even if you sell in another currency. Configurable options use the server adjustment by default; the separate adjustment is optional.
3. **Products to import:** Optionally open **Product Exclusions**. A checked product is *excluded* from import. Save the settings before syncing.
4. **First import:** Open **Manual Sync**, then select **Run sync**. Keep the page open until it finishes; a large catalog can take 30 minutes or longer. Review **Sync logs** for errors and inspect the imported WHMCS products before offering them for sale.
5. **Ongoing sync:** Copy the command generated under **Products / Settings → Sync Schedule** into your server's scheduler. The frequency dropdown changes the suggested command but **does not install a cron job**.

For example, a 15-minute schedule has this form; substitute your actual PHP CLI and WHMCS paths:

```cron
*/15 * * * * /usr/bin/php -q /path/to/whmcs/modules/addons/rspanel/crons/cron.php
```

The Catalog health card shows a green recurring-sync check only after four consecutive successful intervals match the configured schedule. This is **evidence of recurring runs, not proof** that a particular cron entry exists. If the status is not confirmed, check the server scheduler and **Sync logs**.

## Finding your way around

- **Overview:** setup readiness, imported-product count, recent sync status, and the installed versus latest published version. **View changelog →** opens the latest release changes in a modal.
- **Products / Settings:** catalog configuration, optional exclusions, sync schedule, manual sync, and logs.
- **Pending Orders:** place a ReliableSite order for a pending WHMCS service or assign an existing server.
- **Manage Users / Manage Servers:** reseller-account and server management.

## Updating and troubleshooting

From the [latest release](https://github.com/reliablesite/whmcs-reseller-module/releases/latest), download the ZIP asset, back up your installation, and replace the addon files **inside** `modules/addons/rspanel/`. Preserve any local addon-specific configuration files you created. Do not overwrite files elsewhere in WHMCS. The [changelog](docs/CHANGELOG.md) and the module's Overview show the published version and changes.

- **Addon missing from the menu?** Verify the folder path, activation, and your administrator role's Access Control setting.
- **No products imported?** Check the selected group, margin, currencies and USD exchange rate, then inspect **Sync logs**.
- **No recurring sync check?** Ensure the server cron is installed at the configured frequency and that recent syncs completed successfully. The check requires four consecutive intervals.

For implementation details of the optional KVM feature, see [Instant KVM documentation](docs/instant-kvm.md).
