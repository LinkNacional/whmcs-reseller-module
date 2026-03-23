<?php
/**
 * File for class InventoryStructServerListWithDetailsInfoResult
 * @package Inventory
 * @subpackage Structs
 * @author WsdlToPhp Team <contact@wsdltophp.com>
 * @version 20150429-01
 * @date 2016-11-07
 */
/**
 * This class stands for InventoryStructServerListWithDetailsInfoResult originally named ServerListWithDetailsInfoResult
 * Meta informations extracted from the WSDL
 * - from schema : {@link http://api.reliablesite.net/Inventory.svc?xsd=xsd2}
 * @package Inventory
 * @subpackage Structs
 * @author WsdlToPhp Team <contact@wsdltophp.com>
 * @version 20150429-01
 * @date 2016-11-07
 */
class InventoryStructServerListWithDetailsInfoResult extends InventoryWsdlClass
{
    /**
     * The Message
     * Meta informations extracted from the WSDL
     * - minOccurs : 0
     * - nillable : true
     * @var string
     */
    public $Message;
    /**
     * The Result
     * Meta informations extracted from the WSDL
     * - minOccurs : 0
     * @var boolean
     */
    public $Result;
    /**
     * The Result_Code
     * Meta informations extracted from the WSDL
     * - minOccurs : 0
     * @var int
     */
    public $Result_Code;
    /**
     * The ServerDetailsList
     * Meta informations extracted from the WSDL
     * - minOccurs : 0
     * - nillable : true
     * @var InventoryStructArrayOfServer_Details
     */
    public $ServerDetailsList;
    /**
     * Constructor method for ServerListWithDetailsInfoResult
     * @see parent::__construct()
     * @param string $_message
     * @param boolean $_result
     * @param int $_result_Code
     * @param InventoryStructArrayOfServer_Details $_serverDetailsList
     * @return InventoryStructServerListWithDetailsInfoResult
     */
    public function __construct($_message = NULL,$_result = NULL,$_result_Code = NULL,$_serverDetailsList = NULL)
    {
        parent::__construct(array('Message'=>$_message,'Result'=>$_result,'Result_Code'=>$_result_Code,'ServerDetailsList'=>($_serverDetailsList instanceof InventoryStructArrayOfServer_Details)?$_serverDetailsList:new InventoryStructArrayOfServer_Details($_serverDetailsList)),false);
    }
    /**
     * Get Message value
     * @return string|null
     */
    public function getMessage()
    {
        return $this->Message;
    }
    /**
     * Set Message value
     * @param string $_message the Message
     * @return string
     */
    public function setMessage($_message)
    {
        return ($this->Message = $_message);
    }
    /**
     * Get Result value
     * @return boolean|null
     */
    public function getResult()
    {
        return $this->Result;
    }
    /**
     * Set Result value
     * @param boolean $_result the Result
     * @return boolean
     */
    public function setResult($_result)
    {
        return ($this->Result = $_result);
    }
    /**
     * Get Result_Code value
     * @return int|null
     */
    public function getResult_Code()
    {
        return $this->Result_Code;
    }
    /**
     * Set Result_Code value
     * @param int $_result_Code the Result_Code
     * @return int
     */
    public function setResult_Code($_result_Code)
    {
        return ($this->Result_Code = $_result_Code);
    }
    /**
     * Get ServerDetailsList value
     * @return InventoryStructArrayOfServer_Details|null
     */
    public function getServerDetailsList()
    {
        return $this->ServerDetailsList;
    }
    /**
     * Set ServerDetailsList value
     * @param InventoryStructArrayOfServer_Details $_serverDetailsList the ServerDetailsList
     * @return InventoryStructArrayOfServer_Details
     */
    public function setServerDetailsList($_serverDetailsList)
    {
        return ($this->ServerDetailsList = $_serverDetailsList);
    }
    /**
     * Method called when an object has been exported with var_export() functions
     * It allows to return an object instantiated with the values
     * @see InventoryWsdlClass::__set_state()
     * @uses InventoryWsdlClass::__set_state()
     * @param array $_array the exported values
     * @return InventoryStructServerListWithDetailsInfoResult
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
