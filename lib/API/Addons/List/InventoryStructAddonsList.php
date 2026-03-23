<?php
/**
 * File for class InventoryStructAddonsList
 * @package Inventory
 * @subpackage Structs
 * @author WsdlToPhp Team <contact@wsdltophp.com>
 * @version 20150429-01
 * @date 2016-11-07
 */
/**
 * This class stands for InventoryStructAddonsList originally named AddonsList
 * Meta informations extracted from the WSDL
 * - from schema : {@link http://api.reliablesite.net/Inventory.svc?xsd=xsd0}
 * @package Inventory
 * @subpackage Structs
 * @author WsdlToPhp Team <contact@wsdltophp.com>
 * @version 20150429-01
 * @date 2016-11-07
 */
class InventoryStructAddonsList extends InventoryWsdlClass
{
    /**
     * The pStrGroupId
     * Meta informations extracted from the WSDL
     * - minOccurs : 0
     * - nillable : true
     * @var string
     */
    public $pStrGroupId;
    /**
     * Constructor method for AddonsList
     * @see parent::__construct()
     * @param string $_pStrGroupId
     * @return InventoryStructAddonsList
     */
    public function __construct($_pStrGroupId = NULL)
    {
        parent::__construct(array('pStrGroupId'=>$_pStrGroupId),false);
    }
    /**
     * Get pStrGroupId value
     * @return string|null
     */
    public function getPStrGroupId()
    {
        return $this->pStrGroupId;
    }
    /**
     * Set pStrGroupId value
     * @param string $_pStrGroupId the pStrGroupId
     * @return string
     */
    public function setPStrGroupId($_pStrGroupId)
    {
        return ($this->pStrGroupId = $_pStrGroupId);
    }
    /**
     * Method called when an object has been exported with var_export() functions
     * It allows to return an object instantiated with the values
     * @see InventoryWsdlClass::__set_state()
     * @uses InventoryWsdlClass::__set_state()
     * @param array $_array the exported values
     * @return InventoryStructAddonsList
     */
    public static function __set_state(array $_array)
    {
        return parent::__set_state($_array);
    }
    /**
     * Method returning the class name
     * @return string __CLASS__
     */
    public function __toString()
    {
        return __CLASS__;
    }
}
