<?php
use WHMCS\Database\Capsule;

class Inventory_Sync_Product{

    private $sync_log_text = "";

    private $dbQueriesCount = 0;

    /** @var array|null Cached products data from API (persists across syncs within same process) */
    private static $cachedProducts = null;

    /** @var array|null Cached options data from API */
    private static $cachedOptions = null;

    private function clearDB() {
        try{

            /* clear product table */
            Capsule::table('mod_reliablesite_sync')
            ->leftJoin('tblproducts', 'tblproducts.id', '=', 'mod_reliablesite_sync.product_id')
            ->whereNull('tblproducts.id')
            ->delete();
            $this->dbQueriesCount++;

            /* clear addon group table */
            Capsule::table('mod_reliablesite_sync_addongroups')
            ->leftJoin('tblproducts', 'tblproducts.id', '=', 'mod_reliablesite_sync_addongroups.whmcs_product_id')
            ->whereNull('tblproducts.id')
            ->delete();
            $this->dbQueriesCount++;

            /* clear addon table */
            Capsule::table('mod_reliablesite_sync_addons')
            ->leftJoin('tblproducts', 'tblproducts.id', '=', 'mod_reliablesite_sync_addons.whmcs_product_id')
            ->whereNull('tblproducts.id')
            ->delete();
            $this->dbQueriesCount++;
        }
        catch (Exception $e){
            logActivity("ReliableSite: Error in {$e->getMessage()} ");
        }
    }

    public function sync($manual = false) {

        try {

            $hasError = false;
            $time_start = microtime(true);
            error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_WARNING);
            ini_set('display_errors', 1);
            ini_set("memory_limit", "192M");
            if ($manual) {

                $adminId = isset($_SESSION['adminid']) ? $_SESSION['adminid'] : 0;
                $adminUser = Capsule::table('tbladmins')->select('username')->where('id', $adminId)->first();
                $this->dbQueriesCount++;

                $adminUsername = '';

                if($adminUser){
                    $adminUsername = $adminUser->username;
                }
                $this->addLog('Manual sync started by ' .$adminUsername . '.');
            }
            else {
                $this->addLog('Scheduled sync started.');
            }

            $import_package_group = rsGetSettings('import_package_group');
            $import_profit_margin = rsGetSettings('import_profit_margin');

            // Margin type: 'percentage' (default, backwards compatible) or 'fixed' (flat amount in USD)
            $import_margin_type = rsGetSettings('import_margin_type');
            if ($import_margin_type !== 'fixed') {
                $import_margin_type = 'percentage';
            }

            // Config-option margin. When mode != 'custom' (including unset on existing installs),
            // config options inherit the server margin so behaviour stays backwards compatible.
            $config_margin_mode = rsGetSettings('import_config_margin_mode');
            if ($config_margin_mode === 'custom') {
                $config_profit_margin = rsGetSettings('import_config_profit_margin');
                $config_margin_type = rsGetSettings('import_config_margin_type');
                if ($config_margin_type !== 'fixed') {
                    $config_margin_type = 'percentage';
                }
            } else {
                $config_profit_margin = $import_profit_margin;
                $config_margin_type = $import_margin_type;
            }

            $import_currency_ids = rsGetSettings('import_currency_code');

            $import_currency_ids = explode(',', $import_currency_ids);

            $import_config_style = rsGetSettings('import_config_style');
            $import_excluded_products = rsGetSettings('import_excluded_products');

            $import_excluded_products = explode(',', $import_excluded_products);

            $import_setup_fee_default = rsGetSettings('import_setup_fee_default');
            $import_setup_fee_default = is_numeric($import_setup_fee_default) ? (float) $import_setup_fee_default : 0.0;
            $import_setup_fee_overrides = json_decode((string) rsGetSettings('import_setup_fee_overrides'), true);
            if (!is_array($import_setup_fee_overrides)) {
                $import_setup_fee_overrides = [];
            }

            $currenciesResponse = localAPI('GetCurrencies', []);

            //get USD base Rate
            $usdRate = 0;
            foreach($currenciesResponse['currencies']['currency'] as $currency){
                if($currency['code'] == 'USD'){
                    $usdRate = $currency['rate'];
                }
            }

            //get selected currency base rate
            $currencyIdsWithBaseRates = [];
            $currencyRatesById = [];
            $setupFeeCurrencyRate = null;

            foreach($currenciesResponse['currencies']['currency'] as $currency){
                if (isset($currency['id'])) {
                    $currencyRatesById[(int) $currency['id']] = isset($currency['rate']) ? (float) $currency['rate'] : 0.0;
                }
                if (isset($currency['code']) && strtoupper($currency['code']) === 'BRL') {
                    $setupFeeCurrencyRate = isset($currency['rate']) ? (float) $currency['rate'] : null;
                }
            }

            if ($setupFeeCurrencyRate === null && !empty($usdRate)) {
                $setupFeeCurrencyRate = $usdRate;
            }

            if(!empty($usdRate)){
                foreach($import_currency_ids as $currency_id){

                    $hasSetBaseRate = false;

                    foreach($currenciesResponse['currencies']['currency'] as $currency){
                        if($currency['id'] == $currency_id){
                            $baseExchangeRate = $currency['rate']/$usdRate;
                            $currencyIdsWithBaseRates[$currency_id] = $baseExchangeRate;
                            $currencyRatesById[$currency_id] = isset($currency['rate']) ? (float) $currency['rate'] : 0.0;
                            $hasSetBaseRate = true;
                            break;
                        }
                    }

                    if($hasSetBaseRate == false){
                        $this->addLog("Config error. It looks like your selected currency is not setup properly.");

                        $hasError = true;
                        break;
                    }
                }

            }
            else{
                $this->addLog("Config error. Please configure USD currency.");
                $hasError = true;
            }

            if(empty($import_currency_ids)){
                $this->addLog("Config error. Please choose correct currency in module settings and press \"Save\" button");
                $hasError = true;
            }

            if(empty($import_package_group)){
                $this->addLog("Config error. Please choose correct Package group in module settings and press \"Save\" button.");
                $hasError = true;
            }

            if(!is_numeric($import_profit_margin)){
                $this->addLog("Config error. Please choose correct Price adjustment in module settings and press \"Save\" button.");
                $hasError = true;
            }

            if($config_margin_mode === 'custom' && !is_numeric($config_profit_margin)){
                $this->addLog("Config error. Please choose correct Config Option price adjustment in module settings and press \"Save\" button.");
                $hasError = true;
            }

            if(empty($import_config_style)){
                $this->addLog("Config error. Please choose Configuration Style in module settings and press \"Save\" button.");
                $hasError = true;
            }



            if($hasError == false ){



                $this->clearDB();

                // Fetch products from JSON API (returns null if hash unchanged)
                $forceRefresh = $manual;
                $products = Inventory_API::fetchProducts($forceRefresh);
                if ($products === null) {
                    // Hash unchanged — use cached data if available, otherwise force refresh
                    if (self::$cachedProducts !== null) {
                        $products = self::$cachedProducts;
                        $this->addLog('Products data unchanged, using cached data.');
                    } else {
                        $products = Inventory_API::fetchProducts(true);
                        $this->addLog('Products data fetched (first run).');
                    }
                } else {
                    $this->addLog('Products data fetched (' . count($products) . ' products).');
                }
                self::$cachedProducts = $products;

                // Fetch options from JSON API (called ONCE, not per-product)
                $optionsData = Inventory_API::fetchOptions($forceRefresh);
                if ($optionsData === null) {
                    if (self::$cachedOptions !== null) {
                        $optionsData = self::$cachedOptions;
                        $this->addLog('Options data unchanged, using cached data.');
                    } else {
                        $optionsData = Inventory_API::fetchOptions(true);
                        $this->addLog('Options data fetched (first run).');
                    }
                } else {
                    $this->addLog('Options data fetched (' . count($optionsData) . ' option groups).');
                }
                self::$cachedOptions = $optionsData;

                $createdCount = $updatedCount = 0;

                $syncProductData = Capsule::table('mod_reliablesite_sync')
                            ->get();
                $this->dbQueriesCount++;

                $existingProducts = [];
                foreach($syncProductData as $data){
                    $existingProducts[$data->inventory_id]['whmcsProductId'] = $data->product_id;
                    $existingProducts[$data->inventory_id]['configoptions_group_id'] = $data->configoptions_group_id;
                    $existingProducts[$data->inventory_id]['skip_price_sync'] = !empty($data->skip_price_sync);
                }



                foreach ($products as $product) {
                    set_time_limit(0);
                    $productId = $product['product_id'];

                    if (!in_array($productId, $import_excluded_products)) {

                        $setupFee = $import_setup_fee_default;
                        if (isset($import_setup_fee_overrides[$productId]) && is_numeric($import_setup_fee_overrides[$productId])) {
                            $setupFee = (float) $import_setup_fee_overrides[$productId];
                        }
                        if ($setupFee < 0) {
                            $setupFee = 0;
                        }

                        if(isset($existingProducts[$productId])) {
                            $whmcsProductId = $existingProducts[$productId]['whmcsProductId'];
                            $configoptions_group_id = $existingProducts[$productId]['configoptions_group_id'];
                            $skipPriceSync = !empty($existingProducts[$productId]['skip_price_sync']);

                            $this->updateProduct($whmcsProductId, $product, $currencyIdsWithBaseRates, $currencyRatesById, $setupFeeCurrencyRate, $import_profit_margin, $import_margin_type, $skipPriceSync, $setupFee);
                            $this->addLog('Updated product #' . $whmcsProductId . ($skipPriceSync ? ' (price sync skipped)' : ''));
                            $updatedCount++;
                        }
                        else {
                            $whmcsProductId = $this->createProduct($product, $import_package_group, $currencyIdsWithBaseRates, $currencyRatesById, $setupFeeCurrencyRate, $import_profit_margin, $import_margin_type, $setupFee);
                            $this->addLog('Created new product #' . $whmcsProductId . ' (' . $product['description'] . ')');
                            $createdCount++;

                            $configoptions_group_data = Capsule::table('mod_reliablesite_sync')->where('product_id', $whmcsProductId)->first('configoptions_group_id');
                            $configoptions_group_id = $configoptions_group_data->configoptions_group_id;
                            $this->dbQueriesCount++;

                        }

                        $profile = Inventory_API::getProductProfile($product);
                        $this->syncAddons($productId, $whmcsProductId, $configoptions_group_id, $import_config_style, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type, $optionsData, $profile, $product);

                        $this->addLog('');
                    }

                }

            }

            $this->reorderGroupByPrice((int) $import_package_group);

            $time_end = microtime(true);
            $time = $time_end - $time_start;
            $memoryUsage = round(memory_get_usage() / 1024 / 1024);
            $this->addLog("Sync finished. Time spent: " . round($time) . 's. Products created: ' . $createdCount . '. Products updated: ' . $updatedCount . '. Memory used: ~' . $memoryUsage . 'Mb');
            $logText = $this->saveLog();

            // Always log to WHMCS module log
            logModuleCall(
                'rspanel',
                'Sync',
                [
                    'type' => $manual ? 'manual' : 'scheduled',
                    'products_created' => $createdCount,
                    'products_updated' => $updatedCount,
                ],
                $logText,
                [],
                true
            );

            $this->sendReport($logText);

            return $logText;

        }
        catch (\Exception $e) {
            $this->addLog('Error occurred. Please contact Reliablesite with following information. Code: ' . $e->getCode() .
                    '. File: ' . $e->getFile() .
                    '. Line: ' . $e->getLine() .
                    '. Descrition: ' . $e->getMessage() .
                    '. Trace: ' . PHP_EOL . $e->getTraceAsString());
            $logText = $this->saveLog();

            // Always log errors to WHMCS module log
            logModuleCall(
                'rspanel',
                'Sync',
                ['type' => $manual ? 'manual' : 'scheduled'],
                $logText,
                [],
                true
            );

            $this->sendReport($logText);

            return $logText;
        }
    }

    protected function syncAddons($productId, $whmcsProductId, $configoptions_group_id, $config_style, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type, $optionsData, $profile, $product){

        // Determine which groups apply to this product's profile
        $profileGroupIds = Inventory_API::getGroupsForProfile($profile, $product);
        // Only sync groups that actually exist in the API data
        $applicableGroupIds = array_intersect($profileGroupIds, array_map('intval', array_keys($optionsData)));

        $existingAddonGroups = [];

        $addonsGroupData = Capsule::table('mod_reliablesite_sync_addongroups')
                ->where('whmcs_product_id', $whmcsProductId)
                ->get();
        $this->dbQueriesCount++;

        foreach($addonsGroupData as $data){
            $existingAddonGroups[$data->addon_group_id] = $data->configoption_id;
        }

        // Load all existing addon sub-option mappings for this product once. Each row carries
        // the sub-option's current parent config option so that an upstream group re-assignment
        // can be detected below.
        $addonData = Capsule::table('mod_reliablesite_sync_addons')
            ->leftJoin(
                'tblproductconfigoptionssub',
                'tblproductconfigoptionssub.id', '=', 'mod_reliablesite_sync_addons.configoptionsub_id'
            )
            ->where('mod_reliablesite_sync_addons.whmcs_product_id', $whmcsProductId)
            ->get([
                'mod_reliablesite_sync_addons.inventory_addon_id',
                'mod_reliablesite_sync_addons.configoptionsub_id',
                'tblproductconfigoptionssub.configid',
            ]);
        $this->dbQueriesCount++;

        $existingAddons = [];
        foreach($addonData as $data){
            $existingAddons[$data->inventory_addon_id] = [
                'sub_id'   => $data->configoptionsub_id,
                'configid' => $data->configid,
            ];
        }

        // Count of options left in place because a service still has them selected.
        $keptInUse = 0;

        foreach ($applicableGroupIds as $groupId) {
            $group = $optionsData[(string)$groupId];

            if(!isset($existingAddonGroups[$groupId])){
                $configOptionId = $this->createConfigOption($group, $groupId, $whmcsProductId, $configoptions_group_id, $config_style);
            }
            else{
                $configOptionId = $existingAddonGroups[$groupId];
                $this->updateConfigOption($configOptionId, $group, $config_style);
            }

            $options = $group['options'] ?? [];
            usort($options, function($a, $b) {
                return ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0);
            });

            $currentSubIds = [];

            foreach ($options as $addon) {
                $addonId = $addon['addon_id'];
                $existing = isset($existingAddons[$addonId]) ? $existingAddons[$addonId] : null;

                // Re-create when the option is new, when its sub-option row has gone missing,
                // or when the feed moved it into a group other than the one it was synced
                // under. Without the last case the option keeps being updated in its old
                // group and the group it now belongs to is left with nothing in it.
                if ($existing === null || $existing['configid'] === null || (int) $existing['configid'] !== (int) $configOptionId) {

                    if ($existing !== null) {
                        $kept = $this->removeSubOptions([$existing['sub_id']], $whmcsProductId);

                        if (!empty($kept)) {
                            // A service still holds this selection under its old group. Leave
                            // both the option and its mapping alone rather than orphaning the
                            // customer's stored configuration; it moves once that service ends.
                            $keptInUse++;
                            continue;
                        }
                    }

                    $currentSubIds[] = $this->createCOsub($addon, $configOptionId, $whmcsProductId, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type);
                }
                else {
                    $this->updateConfigOptionSub($existing['sub_id'], $addon, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type);
                    $currentSubIds[] = $existing['sub_id'];
                }

            }

            // Drop synced sub-options the feed no longer lists under this group. Without this
            // they stay orderable forever at whatever price they were last synced at, because
            // only whole groups were ever cleaned up. Options added by hand in WHMCS are not
            // tracked here and are deliberately left alone.
            $trackedSubIds = [];
            foreach ($existingAddons as $mapped) {
                if ($mapped['configid'] !== null && (int) $mapped['configid'] === (int) $configOptionId) {
                    $trackedSubIds[] = $mapped['sub_id'];
                }
            }

            $staleSubIds = array_diff($trackedSubIds, $currentSubIds);

            if (!empty($staleSubIds)) {
                $kept = $this->removeSubOptions($staleSubIds, $whmcsProductId);
                $keptInUse += count($kept);
                $removed = count($staleSubIds) - count($kept);

                if ($removed > 0) {
                    $this->addLog('Removed ' . $removed . ' stale sub option(s) from config option #' . $configOptionId . ' (' . $group['description'] . ')');
                }
            }
        }

        // Remove config option groups that no longer apply to this product
        $staleGroupIds = array_diff(array_keys($existingAddonGroups), $applicableGroupIds);

        foreach ($staleGroupIds as $staleGroupId) {
            $staleConfigOptionId = $existingAddonGroups[$staleGroupId];

            // Get all sub-option IDs for this config option
            $subOptionIds = Capsule::table('tblproductconfigoptionssub')
                ->where('configid', $staleConfigOptionId)
                ->pluck('id')->toArray();
            $this->dbQueriesCount++;

            $kept = $this->removeSubOptions($subOptionIds, $whmcsProductId);

            if (!empty($kept)) {
                // Existing services still reference options in this group. Keep the config
                // option and its mapping so their stored configuration keeps resolving —
                // the group is retried on every sync and goes away once nothing uses it.
                $keptInUse += count($kept);
                $this->addLog('Kept config option group #' . $staleGroupId . ' (option #' . $staleConfigOptionId . ') on product #' . $whmcsProductId . '; ' . count($kept) . ' option(s) still selected by existing services');
                continue;
            }

            // Delete the config option itself
            Capsule::table('tblproductconfigoptions')
                ->where('id', $staleConfigOptionId)
                ->delete();
            $this->dbQueriesCount++;

            // Delete group tracking row
            Capsule::table('mod_reliablesite_sync_addongroups')
                ->where('whmcs_product_id', $whmcsProductId)
                ->where('addon_group_id', $staleGroupId)
                ->delete();
            $this->dbQueriesCount++;

            $this->addLog('Removed stale config option group #' . $staleGroupId . ' (option #' . $staleConfigOptionId . ') from product #' . $whmcsProductId);
        }

        if ($keptInUse > 0) {
            $this->addLog('Product #' . $whmcsProductId . ': kept ' . $keptInUse . ' option(s) that no longer apply because existing services still have them selected.');
        }
    }

    /**
     * Delete config sub-options along with their pricing and tracking rows.
     *
     * Sub-options that a service has already selected are skipped — removing one would
     * orphan the customer's stored configuration and break the Order API mapping that
     * rs_buildCreateOrderRequest() builds from these same tables.
     *
     * @param array $subIds          Sub-option ids to remove
     * @param int   $whmcsProductId  Product the mappings belong to
     * @return array The sub-option ids that were kept because they are still in use
     */
    private function removeSubOptions(array $subIds, $whmcsProductId) {

        $subIds = array_values(array_unique(array_map('intval', $subIds)));

        if (empty($subIds)) {
            return [];
        }

        $inUse = Capsule::table('tblhostingconfigoptions')
            ->whereIn('optionid', $subIds)
            ->distinct()
            ->pluck('optionid')->toArray();
        $this->dbQueriesCount++;

        $inUse = array_map('intval', $inUse);
        $removable = array_values(array_diff($subIds, $inUse));

        if (!empty($removable)) {
            // Delete pricing rows for the sub-options
            Capsule::table('tblpricing')
                ->where('type', 'configoptions')
                ->whereIn('relid', $removable)
                ->delete();
            $this->dbQueriesCount++;

            // Delete sub-options from WHMCS
            Capsule::table('tblproductconfigoptionssub')
                ->whereIn('id', $removable)
                ->delete();
            $this->dbQueriesCount++;

            // Delete sub-option tracking rows
            Capsule::table('mod_reliablesite_sync_addons')
                ->where('whmcs_product_id', $whmcsProductId)
                ->whereIn('configoptionsub_id', $removable)
                ->delete();
            $this->dbQueriesCount++;
        }

        return $inUse;
    }

    protected function updateConfigOption($id, $group, $config_style){
        Capsule::table('tblproductconfigoptions')->where('id', $id)->update(array(
            'optionname' => $group['description'],
            'order' => $group['sort_order'] ?? 0,
            'optiontype' => ($config_style == 'dropdown') ? 1 : 2,
        ));
        $this->dbQueriesCount++;
    }

    protected function updateConfigOptionSub($id, $addon, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type) {
        Capsule::table('tblproductconfigoptionssub')->where('id', $id)->update(array(
            'optionname' => $addon['description'],
            'sortorder' => $addon['sort_order'] ?? 0
        ));
        $this->dbQueriesCount++;

        $existingPricing = Capsule::table('tblpricing')
        ->where('type', 'configoptions')
        ->where('relid', $id)
        ->pluck('currency')->toArray();

        $this->dbQueriesCount++;

        $pricing = $addon['pricing'] ?? [];
        $setupFees = $addon['setup_fees'] ?? [];

        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){
            $tblData = $this->buildAddonPricingData($pricing, $setupFees, $config_profit_margin, $config_margin_type, $baseExchangeRate);

            if(in_array($currencyId, $existingPricing)){
                Capsule::table('tblpricing')
                    ->where('type', 'configoptions')
                    ->where('relid', $id)
                    ->where('currency', $currencyId)
                    ->update($tblData);

                $this->dbQueriesCount++;
            }
            else{
                $tblData['type'] = 'configoptions';
                $tblData['currency'] = $currencyId;
                $tblData['relid'] = $id;

                Capsule::table('tblpricing')->insert($tblData);

                $this->dbQueriesCount++;
            }

        }
    }

    protected function createCOsub($addon, $option_id, $whmcsProductId, $currencyIdsWithBaseRates, $config_profit_margin, $config_margin_type) {
        $coSubId = Capsule::table('tblproductconfigoptionssub')->insertGetId(array(
            'configid' => $option_id,
            'optionname' => $addon['description'],
            'sortorder' => $addon['sort_order'] ?? 0
        ));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync_addons')->insertGetId(array(
            'inventory_addon_id' => $addon['addon_id'],
            'configoptionsub_id' => $coSubId,
            'whmcs_product_id' => $whmcsProductId
        ));
        $this->dbQueriesCount++;

        $pricing = $addon['pricing'] ?? [];
        $setupFees = $addon['setup_fees'] ?? [];

        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){
            $tblData = $this->buildAddonPricingData($pricing, $setupFees, $config_profit_margin, $config_margin_type, $baseExchangeRate);
            $tblData['type'] = 'configoptions';
            $tblData['currency'] = $currencyId;
            $tblData['relid'] = $coSubId;

            Capsule::table('tblpricing')->insert($tblData);
        }

        $this->dbQueriesCount++;

        $this->addLog('Created new Config sub option #' . $coSubId . ' (' . $addon['description'] . ')');

        return $coSubId;
    }

    protected function createConfigOption($group, $groupId, $whmcsProductId, $configoptions_group_id, $config_style) {

        $configOptionId = Capsule::table('tblproductconfigoptions')->insertGetId(array(
            'gid' => $configoptions_group_id,
            'optionname' => $group['description'],
            'optiontype' => ($config_style == 'dropdown') ? 1 : 2,
            'order' => $group['sort_order'] ?? 0
        ));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync_addongroups')->insert(array(
            'addon_group_id' => $groupId,
            'configoption_id' => $configOptionId,
            'whmcs_product_id' => $whmcsProductId
        ));
        $this->dbQueriesCount++;

        $this->addLog('Created new Config option #' . $configOptionId . ' (' . $group['description'] . ')');

        return $configOptionId;
    }

    protected function createProduct($product, $import_package_group, $currencyIdsWithBaseRates, $currencyRatesById, $setupFeeCurrencyRate, $import_profit_margin, $import_margin_type, $setupFee = 0) {

        $product_id = Capsule::table('tblproducts')->insertGetId(array(
            'type' => 'other',
            'gid' => $import_package_group,
            'name' => $this->localizeProductName($product['description'] ?? ''),
            'description' => $this->buildDescription($product),
            'hidden' => ((int) ($product['stock'] ?? 0) > 0 ? 0 : 1),
            'showdomainoptions' => 0,
            'welcomeemail' => 17,
            'stockcontrol' => 1,
            'qty' => $product['stock'] ?? 0,
            'paytype' => 'recurring',
            'servertype' => 'autorelease',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ));
        $this->dbQueriesCount++;

        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){
            $tblData = $this->buildProductPricingData($product, $import_profit_margin, $import_margin_type, $baseExchangeRate, $setupFee, $currencyRatesById[$currencyId] ?? 0.0, $setupFeeCurrencyRate);
            $tblData['type'] = 'product';
            $tblData['currency'] = $currencyId;
            $tblData['relid'] = $product_id;

            Capsule::table('tblpricing')->insert($tblData);

            $this->dbQueriesCount++;
        }

        $configOptionGroupId = Capsule::table('tblproductconfiggroups')->insertGetId(array(
            'name' => 'Reliablesite Sync Options (product #' . $product_id . ')',
        ));
        $this->dbQueriesCount++;

        Capsule::table('tblproductconfiglinks')->insert(array('gid' => $configOptionGroupId, 'pid' => $product_id));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync')->insert(array(
            'inventory_id' => $product['product_id'],
            'product_id' => $product_id,
            'configoptions_group_id' => $configOptionGroupId,
            'last_sync' => time()
        ));
        $this->dbQueriesCount++;

        return $product_id;
    }

    protected function updateProduct($product_id, $product, $currencyIdsWithBaseRates, $currencyRatesById, $setupFeeCurrencyRate, $import_profit_margin, $import_margin_type, $skipPriceSync = false, $setupFee = 0) {

        $updateData = array(
            'qty' => $product['stock'] ?? 0,
            'type' => 'other',
            'hidden' => ((int) ($product['stock'] ?? 0) > 0 ? 0 : 1),
        );
        $localizedName = $this->localizeProductName($product['description'] ?? '');
        if ($localizedName !== '') {
            $updateData['name'] = $localizedName;
        }
        $updateData['description'] = $this->buildDescription($product);
        Capsule::table('tblproducts')->where('id', $product_id)->update($updateData);
        $this->dbQueriesCount++;

        $existingPricing = Capsule::table('tblpricing')
        ->where('type', 'product')
        ->where('relid', $product_id)
        ->pluck('currency')->toArray();

        $this->dbQueriesCount++;

       foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){

            $tblData = $skipPriceSync
                ? $this->buildProductSetupFeeData($setupFee, $currencyRatesById[$currencyId] ?? 0.0, $setupFeeCurrencyRate)
                : $this->buildProductPricingData($product, $import_profit_margin, $import_margin_type, $baseExchangeRate, $setupFee, $currencyRatesById[$currencyId] ?? 0.0, $setupFeeCurrencyRate);

            if(in_array($currencyId, $existingPricing)){
                Capsule::table('tblpricing')
                    ->where('type', 'product')
                    ->where('relid', $product_id)
                    ->where('currency', $currencyId)
                    ->update($tblData);

                $this->dbQueriesCount++;
            }
            else{
                $tblData['type'] = 'product';
                $tblData['currency'] = $currencyId;
                $tblData['relid'] = $product_id;

                Capsule::table('tblpricing')->insert($tblData);

                $this->dbQueriesCount++;
            }


        }
    }

    /**
     * Build the pricing data array for a product from the JSON API data.
     */
    private function buildProductPricingData($product, $margin, $marginType, $baseExchangeRate, $setupFee = 0, $targetCurrencyRate = 0, $setupFeeCurrencyRate = null) {
        $pricing = $product['pricing'] ?? [];
        $monthly = $pricing['monthly'] ?? ($product['monthly_price'] ?? 0);
        $semiAnnual = $pricing['semi_annual'] ?? null;
        $annual = $pricing['annual'] ?? null;
        $biennial = $pricing['biennial'] ?? null;
        $setupFeeData = $this->buildProductSetupFeeData($setupFee, $targetCurrencyRate, $setupFeeCurrencyRate);

        return array_merge($setupFeeData, [
            'monthly' => $this->setupPrice($monthly, $margin, $marginType, $baseExchangeRate),
            'quarterly' => '-1.00',
            'semiannually' => $semiAnnual !== null ? $this->setupPrice($semiAnnual, $margin, $marginType, $baseExchangeRate) : '-1.00',
            'annually' => $annual !== null ? $this->setupPrice($annual, $margin, $marginType, $baseExchangeRate) : '-1.00',
            'biennially' => $biennial !== null ? $this->setupPrice($biennial, $margin, $marginType, $baseExchangeRate) : '-1.00',
            'triennially' => '-1.00',
        ]);
    }

    private function buildProductSetupFeeData($setupFee, $targetCurrencyRate, $setupFeeCurrencyRate = null) {
        $setupFee = is_numeric($setupFee) ? (float) $setupFee : 0;
        if ($setupFee < 0) {
            $setupFee = 0;
        }

        if ($setupFeeCurrencyRate === null || $setupFeeCurrencyRate <= 0) {
            $setupFeeCurrencyRate = 1.0;
        }
        if ($targetCurrencyRate <= 0) {
            $targetCurrencyRate = $setupFeeCurrencyRate;
        }

        $setupFeeValue = $setupFee * ($targetCurrencyRate / $setupFeeCurrencyRate);
        $setupFeeValue = number_format($setupFeeValue, 2, '.', '');

        return [
            'msetupfee' => $setupFeeValue,
            'qsetupfee' => $setupFeeValue,
            'ssetupfee' => $setupFeeValue,
            'asetupfee' => $setupFeeValue,
            'bsetupfee' => $setupFeeValue,
            'tsetupfee' => $setupFeeValue,
        ];
    }

    /**
     * Build the pricing data array for an addon/option from the JSON API data.
     */
    private function buildAddonPricingData($pricing, $setupFees, $margin, $marginType, $baseExchangeRate) {
        $triennial = $pricing['triennial'] ?? 0;
        // Triennial 0 from API means disabled, map to -1.00
        $triennialPrice = ($triennial > 0) ? $this->setupPrice($triennial, $margin, $marginType, $baseExchangeRate) : '-1.00';

        return [
            'msetupfee' => $this->setupPrice($setupFees['monthly'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'qsetupfee' => $this->setupPrice($setupFees['quarterly'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'ssetupfee' => $this->setupPrice($setupFees['semi_annual'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'asetupfee' => $this->setupPrice($setupFees['annual'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'bsetupfee' => $this->setupPrice($setupFees['biennial'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'tsetupfee' => '0.00',
            'monthly' => $this->setupPrice($pricing['monthly'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'quarterly' => $this->setupPrice($pricing['quarterly'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'semiannually' => $this->setupPrice($pricing['semi_annual'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'annually' => $this->setupPrice($pricing['annual'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'biennially' => $this->setupPrice($pricing['biennial'] ?? 0, $margin, $marginType, $baseExchangeRate),
            'triennially' => $triennialPrice,
        ];
    }

    /**
     * Build a product description from structured API data.
     */
    /**
     * Localize the provider product name for the Brazilian storefront.
     */
    private function localizeProductName($description)
    {
        $name = trim((string) $description);
        if ($name === '') {
            return '';
        }
        $name = preg_replace('/^Rapid Deploy Server\s*-\s*/i', 'Servidor Dedicado ', $name);
        $name = preg_replace('/^Pre-Order\s*-\s*/i', 'Pré-venda ', $name);
        $name = str_replace(
            array('(MIA)', '(PNJ)', '(LAX)', '(DFW)', '(QRO)', '(MX)', '(AMS)'),
            array('— Miami', '— Nova York', '— Los Angeles', '— Dallas', '— Querétaro', '— México', '— Amsterdã'),
            $name
        );
        if (stripos($name, 'Servidor Dedicado') !== 0 && stripos($name, 'Pré-venda') !== 0) {
            $name = 'Servidor Dedicado ' . $name;
        }
        $name = preg_replace('/(\d+)\s+(GB|TB)\b/i', '$1$2', $name);
        $name = trim(preg_replace('/\s+/', ' ', $name));
        return rtrim($name, " -—");
    }

    private function buildDescription($product) {
        $cpu = $product['cpu'] ?? [];
        $ram = $product['ram'] ?? [];
        $storage = $product['storage'] ?? [];
        $dcRaw = trim((string) ($product['data_center'] ?? ''));
        $dcMap = array(
            'Miami (MIA)' => 'Miami',
            'New York City Metro (PNJ)' => 'Nova York',
            'Los Angeles (LAX)' => 'Los Angeles',
            'Dallas (DFW)' => 'Dallas',
            'Querétaro (QRO)' => 'Querétaro',
            'México (MX)' => 'México',
            'Amsterdam (NL)' => 'Amsterdã',
            'Amsterdam (AMS)' => 'Amsterdã',
        );
        $dc = isset($dcMap[$dcRaw]) ? $dcMap[$dcRaw] : preg_replace('/\s*\([A-Z]+\)$/', '', $dcRaw);

        $items = [];
        if (!empty($cpu['cores']) && $cpu['cores'] > 0) {
            $cpuStr = trim(($cpu['brand'] ?? '') . ' ' . ($cpu['model'] ?? ''));
            $cpuStr .= ' (' . $cpu['cores'] . 'C / ' . ($cpu['threads'] ?? $cpu['cores']) . 'T)';
            $items[] = 'Processador: ' . htmlspecialchars(trim($cpuStr));
        }
        if (!empty($ram['capacity'])) {
            $items[] = 'Memória RAM: ' . htmlspecialchars(trim($ram['capacity'] . ' ' . ($ram['type'] ?? '')));
        }
        if (!empty($storage)) {
            $grouped = array();
            foreach ($storage as $disk) {
                $size = trim((string) ($disk['size'] ?? '?'));
                $type = trim((string) ($disk['type'] ?? ''));
                if (strtoupper($type) === 'NVME') {
                    $type = 'NVMe';
                }
                $key = $size . '|' . $type;
                $grouped[$key] = ($grouped[$key] ?? 0) + (int) ($disk['count'] ?? 1);
            }
            $disks = array();
            foreach ($grouped as $key => $count) {
                list($size, $type) = explode('|', $key, 2);
                $disks[] = $count . 'x ' . $size . ($type !== '' ? ' ' . $type : '');
            }
            $items[] = 'Armazenamento: ' . htmlspecialchars(implode(', ', $disks));
        }
        if ($dc !== '') {
            $items[] = 'Data center: ' . htmlspecialchars($dc);
        }
        $items[] = 'Rede 1 Gbps ilimitada:';
        $items[] = 'Proteção DDoS inclusa:';
        $items[] = 'Acesso KVM/IPMI incluso:';
        $items[] = 'Acesso root incluso:';
        $items[] = '1x IPv4 incluso:';
        $items[] = '1x IPv6 incluso:';

        if (empty($items)) {
            return $product['description'] ?? '';
        }

        $intro = 'Servidor dedicado bare metal de alto desempenho';
        if ($dc !== '') {
            $intro .= ' no data center ' . $dc;
        }
        $intro .= ', configurado para cargas de produção que exigem recursos exclusivos e disponibilidade.';

        return '<p>' . htmlspecialchars($intro) . '</p>' . "\n" . implode("\n", $items);
    }

    /**
     * Use this function to set up pricing with the desired margin.
     * $marginType is 'percentage' (markup applied after FX conversion) or
     * 'fixed' (flat USD amount added before FX conversion).
     */
    private function setupPrice($price, $margin, $marginType, $baseExchangeRate){

        // Pass through disabled pricing
        if ($price < 0) {
            return number_format($price, 2, '.', '');
        }

        $margin = is_numeric($margin) ? (float)$margin : 0;

        if($price > 0){
            if ($marginType === 'fixed') {
                // Fixed margin is entered in USD and converted to target currency alongside the base price
                $price = ($price + $margin) * $baseExchangeRate;
            } else {
                $price = $price * $baseExchangeRate; /*convert from USD to selected currency */
                $price = ($price + (($price*$margin)/100));
            }

            // Clamp to zero — WHMCS does not support negative prices
            if ($price < 0) {
                $price = 0;
            }
        }

        $finalPrice = number_format($price, 2, '.', '');

        return $finalPrice;
    }
    private function addLog($message){
        $this->sync_log_text .= '[' . date('Y-m-d H:i:s') . '] '.$message . PHP_EOL;
    }

    /**
     * Keep the imported group sorted by monthly price (WHMCS product order field).
     */
    private function reorderGroupByPrice($groupId)
    {
        try {
            if (!$groupId) {
                return;
            }
            $usdId = Capsule::table('tblcurrencies')->where('code', 'USD')->value('id');
            if (!$usdId) {
                return;
            }
            $rows = Capsule::table('tblproducts as p')
                ->join('tblpricing as pr', function ($join) use ($usdId) {
                    $join->on('pr.relid', '=', 'p.id')
                        ->where('pr.type', '=', 'product')
                        ->where('pr.currency', '=', $usdId);
                })
                ->where('p.gid', $groupId)
                ->orderBy('pr.monthly', 'asc')
                ->orderBy('p.id', 'asc')
                ->get(['p.id']);

            $i = 1;
            foreach ($rows as $row) {
                Capsule::table('tblproducts')->where('id', $row->id)->update(['order' => $i]);
                $i++;
            }
        } catch (\Throwable $e) {
            // Non-fatal: sorting is cosmetic.
        }
    }

    private function saveLog() {

        Capsule::table('mod_reliablesite_sync_logs')->insert(array(
            'date' => time(),
            'log' => $this->sync_log_text
        ));
        $this->dbQueriesCount++;

        $logText = $this->sync_log_text;

        $this->sync_log_text = '';

        return $logText;
    }

    private function sendReport($log){
        $enableCronEmail = rsGetSettings('import_enable_cron_email');
        if ($enableCronEmail == 'yes') {
            rs_send_sync_report('ReliableSite Sync Report', [
                'sync_log' => $log,
            ]);
        }
    }

}
