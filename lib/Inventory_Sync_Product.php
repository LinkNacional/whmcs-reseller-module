<?php
use WHMCS\Database\Capsule;

class Inventory_Sync_Product{

    private $sync_log_text = "";
    
    private $dbQueriesCount = 0;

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

            /* clear product table */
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
                $this->addLog('Cron sync started.');
            }


            $import_package_group = rsGetSettings('import_package_group');
            $import_profit_margin = rsGetSettings('import_profit_margin');
            
            $import_currency_ids = rsGetSettings('import_currency_code');

            $import_currency_ids = explode(',', $import_currency_ids);

            $import_config_style = rsGetSettings('import_config_style');
            $import_excluded_products = rsGetSettings('import_excluded_products');

            $import_excluded_products = explode(',', $import_excluded_products);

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

            

            if(!empty($usdRate)){
                foreach($import_currency_ids as $currency_id){
                    
                    $hasSetBaseRate = false;

                    foreach($currenciesResponse['currencies']['currency'] as $currency){
                        if($currency['id'] == $currency_id){
                            $baseExchangeRate = $currency['rate']/$usdRate;
                            $currencyIdsWithBaseRates[$currency_id] = $baseExchangeRate;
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

            if(empty($import_profit_margin)){
                $this->addLog("Config error. Please choose correct Price adjustment in module settings and press \"Save\" button.");
                $hasError = true;
            }

            if(empty($import_config_style)){
                $this->addLog("Config error. Please choose Configuration Style in module settings and press \"Save\" button.");
                $hasError = true;
            }

           

            if($hasError == false ){

                

                $this->clearDB();

                $inventoryAPIObject = rs_getInventoryAPIObj();
                $servers = $inventoryAPIObject::getServers();

                $createdCount = $updatedCount = 0;


                $syncProductData = Capsule::table('mod_reliablesite_sync')
                            ->get();
                $this->dbQueriesCount++;            

                $existingProducts = [];
                foreach($syncProductData as $data){
                    $existingProducts[$data->inventory_id]['whmcsProductId'] = $data->product_id;
                    $existingProducts[$data->inventory_id]['configoptions_group_id'] = $data->configoptions_group_id;
                }

                

                foreach ($servers as $server) {
                    set_time_limit(0);
                    if (!in_array($server->Product_Id, $import_excluded_products)) {
                       
                        if(isset($existingProducts[$server->Product_Id])) {
                            $whmcsProductId = $existingProducts[$server->Product_Id]['whmcsProductId'];
                            $configoptions_group_id = $existingProducts[$server->Product_Id]['whmcsProductId'];

                            $this->updateProduct($whmcsProductId, $server, $currencyIdsWithBaseRates, $import_profit_margin);
                            $this->addLog('Updated product #' . $whmcsProductId);
                            $updatedCount++;
                        } 
                        else {
                            $whmcsProductId = $this->createProduct($server, $import_package_group, $currencyIdsWithBaseRates, $import_profit_margin);
                            $this->addLog('Created new product #' . $whmcsProductId . '(' . $server->Description . ')');
                            $createdCount++;

                            $configoptions_group_data = Capsule::table('mod_reliablesite_sync')->where('product_id', $whmcsProductId)->first('configoptions_group_id');
                            $configoptions_group_id = $configoptions_group_data->configoptions_group_id;
                            $this->dbQueriesCount++;
                          
                        }

                        $this->syncAddons($server->Product_Id, $whmcsProductId, $configoptions_group_id, $import_config_style, $currencyIdsWithBaseRates, $import_profit_margin);

                        $this->addLog('');
                    }
                    
                }
           
            }

            $time_end = microtime(true);
            $time = $time_end - $time_start;
            $memoryUsage = round(memory_get_usage() / 1024 / 1024);
            $this->addLog("Sync finished. Time spent: " . round($time) . 's. Products created: ' . $createdCount . '. Products updated: ' . $updatedCount . '. Memory used: ~' . $memoryUsage . 'Mb');
            $logText = $this->saveLog();

            /*send report to admin*/
            if($manual == false){
                $this->sendReport($logText);
            }

            return $logText;

        } 
        catch (\SoapFault $e) {
            $this->addLog('Error occurred. Please try to restart sync. If error persists contact Reliablesite with following information: API is unavailable. ' . $e->getMessage());
            $logText = $this->saveLog();
            return $logText;
        } 
        catch (\Exception $e) {
            $this->addLog('Error occurred. Please contact Reliablesite with following information. Code: ' . $e->getCode() . 
                    '. File: ' . $e->getFile() . 
                    '. Line: ' . $e->getLine() . 
                    '. Descrition: ' . $e->getMessage() . 
                    '. Trace: ' . PHP_EOL . $e->getTraceAsString());
            $logText = $this->saveLog();
            return $logText;
        }
    }

    protected function syncAddons($productId, $whmcsProductId, $configoptions_group_id, $config_style, $currencyIdsWithBaseRates, $import_profit_margin){

        $inventoryAPIObject = rs_getInventoryAPIObj();
        //$this->addLog('Sent Addon group API Call');
        $addonGroups = $inventoryAPIObject::getAddonGroups($productId);
        //$this->addLog('Received Addon group API Response');
        $existingAddonGroups = [];
        
        $addonsGroupData = Capsule::table('mod_reliablesite_sync_addongroups')              
                ->where('whmcs_product_id', $whmcsProductId)
                ->get();                
        $this->dbQueriesCount++;        

        foreach($addonsGroupData as $data){
            $existingAddonGroups[$data->addon_group_id] = $data->configoption_id;
        }
        
        foreach ($addonGroups as $group) {
            
            //$configOptionId = $this->getConfigOption($group->Group_Id, $whmcsProductId);
            
            if(!isset($existingAddonGroups[$group->Group_Id])){
                $configOptionId = $this->createConfigOption($group, $whmcsProductId, $configoptions_group_id, $config_style);
            } 
            else{
                $configOptionId = $existingAddonGroups[$group->Group_Id];
                $this->updateConfigOption($configOptionId, $group, $config_style);
            }

            $addonData = Capsule::table('mod_reliablesite_sync_addons')              
                ->where('whmcs_product_id', $whmcsProductId)
                ->get();
            $this->dbQueriesCount++;       

            $existingAddons = [];
            foreach($addonData as $data){
                $existingAddons[$data->inventory_addon_id] = $data->configoptionsub_id;
            }

            foreach ($group->addons as $addon) {

                if (!isset($existingAddons[$addon->Addon_Id])) {
                    $configOptionSubId = $this->createCOsub($addon, $configOptionId, $whmcsProductId, $currencyIdsWithBaseRates, $import_profit_margin);
                } 
                else {
                    $configOptionSubId = $existingAddons[$addon->Addon_Id];
                    $this->updateConfigOptionSub($configOptionSubId, $addon, $currencyIdsWithBaseRates, $import_profit_margin);
                }
                
            }
        }
    }

    protected function updateConfigOption($id, $group, $config_style){
        Capsule::table('tblproductconfigoptions')->where('id', $id)->update(array(
            'optionname' => $group->Description,
            'order' => $group->Sort_Order,
            'optiontype' => ($config_style == 'dropdown') ? 1 : 2, //Dropdown
        ));
        $this->dbQueriesCount++;
    }

    protected function updateConfigOptionSub($id, $addon, $currencyIdsWithBaseRates, $import_profit_margin) {
        $coSubId = Capsule::table('tblproductconfigoptionssub')->where('id', $id)->update(array(
            'optionname' => $addon->AddonDescription,
            'sortorder' => $addon->Sort_Order
        ));
        $this->dbQueriesCount++;

        $existingPricing = Capsule::table('tblpricing')
        ->where('type', 'configoptions')
        ->where('relid', $id)
        ->pluck('currency')->toArray();

        $this->dbQueriesCount++;

        
        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){
            $tblData = [
                'msetupfee' => $this->setupPrice($addon->Setup_1_Month, $import_profit_margin, $baseExchangeRate),
                'qsetupfee' => $this->setupPrice($addon->Setup_3_Month, $import_profit_margin, $baseExchangeRate),
                'ssetupfee' => $this->setupPrice($addon->Setup_6_Month, $import_profit_margin, $baseExchangeRate),
                'asetupfee' => $this->setupPrice($addon->Setup_12_Month, $import_profit_margin, $baseExchangeRate),
                'bsetupfee' => $this->setupPrice($addon->Setup_24_Month, $import_profit_margin, $baseExchangeRate),
                'tsetupfee' => $this->setupPrice($addon->Setup_36_Month, $import_profit_margin, $baseExchangeRate),
                'monthly' => $this->setupPrice($addon->Recurring_1_Month, $import_profit_margin, $baseExchangeRate),
                'quarterly' => $this->setupPrice($addon->Recurring_3_Month, $import_profit_margin, $baseExchangeRate),
                'semiannually' => $this->setupPrice($addon->Recurring_6_Month, $import_profit_margin, $baseExchangeRate),
                'annually' => $this->setupPrice($addon->Recurring_12_Month, $import_profit_margin, $baseExchangeRate),
                'biennially' => $this->setupPrice($addon->Recurring_24_Month, $import_profit_margin, $baseExchangeRate),
                'triennially' => $this->setupPrice($addon->Recurring_36_Month, $import_profit_margin, $baseExchangeRate)
            ];


            if(in_array($currencyId, $existingPricing)){
                //update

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

    protected function createCOsub(InventoryStructAddons_Details $addon, $option_id, $whmcsProductId, $currencyIdsWithBaseRates, $import_profit_margin) {
        $coSubId = Capsule::table('tblproductconfigoptionssub')->insertGetId(array(
            'configid' => $option_id,
            'optionname' => $addon->AddonDescription,
            'sortorder' => $addon->Sort_Order
        ));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync_addons')->insertGetId(array(
            'inventory_addon_id' => $addon->Addon_Id,
            'configoptionsub_id' => $coSubId,
            'whmcs_product_id' => $whmcsProductId
        ));
        $this->dbQueriesCount++;

        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){

            Capsule::table('tblpricing')->insert(array(
                'type' => 'configoptions',
                'currency' => $currencyId,
                'relid' => $coSubId,
                'msetupfee' => $this->setupPrice($addon->Setup_1_Month, $import_profit_margin, $baseExchangeRate),
                'qsetupfee' => $this->setupPrice($addon->Setup_3_Month, $import_profit_margin, $baseExchangeRate),
                'ssetupfee' => $this->setupPrice($addon->Setup_6_Month, $import_profit_margin, $baseExchangeRate),
                'asetupfee' => $this->setupPrice($addon->Setup_12_Month, $import_profit_margin, $baseExchangeRate),
                'bsetupfee' => $this->setupPrice($addon->Setup_24_Month, $import_profit_margin, $baseExchangeRate),
                'tsetupfee' => $this->setupPrice($addon->Setup_36_Month, $import_profit_margin, $baseExchangeRate),
                'monthly' => $this->setupPrice($addon->Recurring_1_Month, $import_profit_margin, $baseExchangeRate),
                'quarterly' => $this->setupPrice($addon->Recurring_3_Month, $import_profit_margin, $baseExchangeRate),
                'semiannually' => $this->setupPrice($addon->Recurring_6_Month, $import_profit_margin, $baseExchangeRate),
                'annually' => $this->setupPrice($addon->Recurring_12_Month, $import_profit_margin, $baseExchangeRate),
                'biennially' => $this->setupPrice($addon->Recurring_24_Month, $import_profit_margin, $baseExchangeRate),
                'triennially' => $this->setupPrice($addon->Recurring_36_Month, $import_profit_margin, $baseExchangeRate)
            ));
        }

        $this->dbQueriesCount++;

        $this->addLog('Created new Config sub option #' . $coSubId . '(' . $addon->AddonDescription . ')');

        return $coSubId;
    }

    protected function createConfigOption(InventoryStructAddonGroups_Details $group, $whmcsProductId, $configoptions_group_id, $config_style) {

        $configOptionId = Capsule::table('tblproductconfigoptions')->insertGetId(array(
            'gid' => $configoptions_group_id,
            'optionname' => $group->Description,
            'optiontype' => ($config_style == 'dropdown') ? 1 : 2, //Dropdown
            'order' => $group->Sort_Order
        ));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync_addongroups')->insert(array(
            'addon_group_id' => $group->Group_Id,
            'configoption_id' => $configOptionId,
            'whmcs_product_id' => $whmcsProductId
        ));
        $this->dbQueriesCount++;

        $this->addLog('Created new Config option #' . $configOptionId . '(' . $group->Description . ')');

        return $configOptionId;
    }

    protected function createProduct($server, $import_package_group, $currencyIdsWithBaseRates, $import_profit_margin) {
        
        
        
        $product_id = Capsule::table('tblproducts')->insertGetId(array(
            'type' => 'server',
            'gid' => $import_package_group,
            'name' => $server->Description,
            'description' => $server->Detail,
            'hidden' => 0,
            'showdomainoptions' => 0,
            'welcomeemail' => 17, //Dedicated/VPS Server Welcome Email
            'stockcontrol' => 1,
            'qty' => $server->Stock,
            'paytype' => 'recurring',
            'servertype' => 'autorelease',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ));

        $this->dbQueriesCount++;

        foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){
            
            Capsule::table('tblpricing')->insert(array(
                'type' => 'product',
                'currency' => $currencyId,
                'relid' => $product_id,
                'msetupfee' => $this->setupPrice($server->Setup_1_Month, $import_profit_margin, $baseExchangeRate),
                'qsetupfee' => $this->setupPrice($server->Setup_3_Month, $import_profit_margin, $baseExchangeRate),
                'ssetupfee' => $this->setupPrice($server->Setup_6_Month, $import_profit_margin, $baseExchangeRate),
                'asetupfee' => $this->setupPrice($server->Setup_12_Month, $import_profit_margin, $baseExchangeRate),
                'bsetupfee' => $this->setupPrice($server->Setup_24_Month, $import_profit_margin, $baseExchangeRate),
                'tsetupfee' => $this->setupPrice($server->Setup_36_Month, $import_profit_margin, $baseExchangeRate),
                'monthly' => $this->setupPrice($server->Recurring_1_Month, $import_profit_margin, $baseExchangeRate),
                'quarterly' => $this->setupPrice($server->Recurring_3_Month, $import_profit_margin, $baseExchangeRate),
                'semiannually' => $this->setupPrice($server->Recurring_6_Month, $import_profit_margin, $baseExchangeRate),
                'annually' => $this->setupPrice($server->Recurring_12_Month, $import_profit_margin, $baseExchangeRate),
                'biennially' => $this->setupPrice($server->Recurring_24_Month, $import_profit_margin, $baseExchangeRate),
                'triennially' => $this->setupPrice($server->Recurring_36_Month, $import_profit_margin, $baseExchangeRate)
            ));
            
            $this->dbQueriesCount++;
        }


        $configOptionGroupId = Capsule::table('tblproductconfiggroups')->insertGetId(array(
            'name' => 'Reliablesite Sync Options (product #' . $product_id . ')',
        ));
        $this->dbQueriesCount++;

        Capsule::table('tblproductconfiglinks')->insert(array('gid' => $configOptionGroupId, 'pid' => $product_id));
        $this->dbQueriesCount++;

        Capsule::table('mod_reliablesite_sync')->insert(array(
            'inventory_id' => $server->Product_Id,
            'product_id' => $product_id,
            'configoptions_group_id' => $configOptionGroupId,
            'last_sync' => time()
        ));
        $this->dbQueriesCount++;
        
        return $product_id;
    }

    protected function updateProduct($product_id, InventoryStructServer_Details $server, $currencyIdsWithBaseRates, $import_profit_margin) {
        
        Capsule::table('tblproducts')->where('id', $product_id)->update(array(
            'qty' => $server->Stock
        ));

        $this->dbQueriesCount++;

        
        $existingPricing = Capsule::table('tblpricing')
        ->where('type', 'product')
        ->where('relid', $product_id)
        ->pluck('currency')->toArray();

        $this->dbQueriesCount++;

       foreach($currencyIdsWithBaseRates as $currencyId => $baseExchangeRate){

            $tblData = [
                'msetupfee' => $this->setupPrice($server->Setup_1_Month, $import_profit_margin, $baseExchangeRate),
                'qsetupfee' => $this->setupPrice($server->Setup_3_Month, $import_profit_margin, $baseExchangeRate),
                'ssetupfee' => $this->setupPrice($server->Setup_6_Month, $import_profit_margin, $baseExchangeRate),
                'asetupfee' => $this->setupPrice($server->Setup_12_Month, $import_profit_margin, $baseExchangeRate),
                'bsetupfee' => $this->setupPrice($server->Setup_24_Month, $import_profit_margin, $baseExchangeRate),
                'tsetupfee' => $this->setupPrice($server->Setup_36_Month, $import_profit_margin, $baseExchangeRate),
                'monthly' => $this->setupPrice($server->Recurring_1_Month, $import_profit_margin, $baseExchangeRate),
                'quarterly' => $this->setupPrice($server->Recurring_3_Month, $import_profit_margin, $baseExchangeRate),
                'semiannually' => $this->setupPrice($server->Recurring_6_Month, $import_profit_margin, $baseExchangeRate),
                'annually' => $this->setupPrice($server->Recurring_12_Month, $import_profit_margin, $baseExchangeRate),
                'biennially' => $this->setupPrice($server->Recurring_24_Month, $import_profit_margin, $baseExchangeRate),
                'triennially' => $this->setupPrice($server->Recurring_36_Month, $import_profit_margin, $baseExchangeRate)
            ];

            if(in_array($currencyId, $existingPricing)){
                //update

                Capsule::table('tblpricing')
                    ->where('type', 'product')
                    ->where('relid', $product_id)
                    ->where('currency', $currencyId)
                    ->update($tblData);
                
                
               
                $this->dbQueriesCount++;
            }
            else{
                //insert
                $tblData['type'] = 'product';
                $tblData['currency'] = $currencyId;
                $tblData['relid'] = $product_id;

                Capsule::table('tblpricing')->insert($tblData);
                    
                $this->dbQueriesCount++;
            }

            
        }
    }

    
    /**
     * Use this function to set up product pricing with the desired margin
     */
    private function setupPrice($price, $margin, $baseExchangeRate){
        
        
        if($price > 0){
            $price = $price * $baseExchangeRate; /*convert from USD to selected currency */
            $price = ($price + (($price*$margin)/100));
        }

        $finalPrice = number_format($price, 2, '.', '');

        return $finalPrice;
    }
    private function addLog($message){
        $this->sync_log_text .= '[' . date('Y-m-d H:i:s') . '] '.$message . PHP_EOL;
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
            $result = localAPI('sendadminemail', [
                "customsubject" => 'ReliableSite Inventory Sync Report',
                "custommessage" => nl2br($log)
            ]
            );

            
        }
    }

}
