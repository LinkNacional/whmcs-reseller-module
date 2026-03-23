<?php

require_once __DIR__ . '/API/InventoryAutoload.php';


class Inventory_API {

    /**
     * 
     * @throws Exception
     */
    public static function getServers() {
        $inventory = new InventoryServiceServers();
        if ($inventory->ServersList()) {
            $result = $inventory->getResult()->ServersListResult;
            if ($result->Result_Code > 0) {
                throw new Exception($result->Message);
            }
            return $result->ServerDetailsList->Server_Details;
        }
    }

    /**
     * 
     * @return InventoryStructAddonGroups_Details
     */
    public static function getAddonGroups($product_id) {
        $inventory = new InventoryServiceAddon(new InventoryStructAddonsList());
        if ($inventory->AddonGroupsList(new InventoryStructAddonGroupsList($product_id))) {
            $result = $inventory->getResult()->AddonGroupsListResult;
            if ($result->Result_Code > 0) {
                throw new Exception($result->Message);
            }
            $addonGroups = $result->AddonGroupsDetailsList->AddonGroups_Details;
            usort($addonGroups, array('Inventory_API', 'cmp'));
            foreach ($addonGroups as &$group) {
                $group->addons = self::getAddonsByGroup($group->Group_Id);
            }
            return $addonGroups;
        }
    }

    protected static function cmp($a, $b) {
        //return $a->Sort_Order > $b->Sort_Order;
        if($a->Sort_Order == $b->Sort_Order){
            return 0;
        }
        return ($a->Sort_Order < $b->Sort_Order) ? -1 : 1;
    }

    /**
     * 
     * @param int $groupId
     * @return InventoryStructAddons_Details
     * @throws Exception
     */
    protected static function getAddonsByGroup($groupId) {
        $inventory = new InventoryServiceAddons();
        if ($inventory->AddonsList(new InventoryStructAddonsList($groupId))) {
            $result = $inventory->getResult()->AddonsListResult;
            if ($result->Result_Code > 0) {
                throw new Exception($result->Message);
            }
            $addons = $result->AddonsDetailsList->Addons_Details;
            usort($addons, array('Inventory_API', 'cmp'));
            return $addons;
        }
    }

}
