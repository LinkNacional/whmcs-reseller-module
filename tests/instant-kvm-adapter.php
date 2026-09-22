<?php
// Synthetic WHMCS identity/database adapter fixtures; never boot real WHMCS.
namespace WHMCS\Authentication {
    class CurrentUser {
        public static $user; public static $client; public static $admin;
        public function user() { return self::$user; }
        public function client() { return self::$client; }
        public function admin() { return self::$admin; }
    }
}
namespace WHMCS\Database {
    class Capsule {
        public static $rows = [];
        public static function table($table) { return new Query($table); }
    }
    class Query {
        private $table; private $where = [];
        public function __construct($table) { $this->table=$table; }
        public function join(...$args) { return $this; }
        public function where($key,$value) { $this->where[$key]=$value; return $this; }
        public function first($columns = []) {
            foreach (Capsule::$rows[$this->table] ?? [] as $row) {
                foreach ($this->where as $key=>$value) if (($row[$key] ?? null) != $value) continue 2;
                return (object)$row;
            }
            return null;
        }
        public function value($key) { $row=$this->first(); return $row->$key ?? null; }
    }
}
namespace {
    require __DIR__.'/../lib/instant_kvm.php';
    use WHMCS\Authentication\CurrentUser;
    use WHMCS\Database\Capsule;
    $count=0;
    function check($value) { global $count; ++$count; if (!$value) throw new \Exception('Adapter assertion failed #'.$count); }
    function denied($fn) { try { $fn(); } catch (\RuntimeException $e) { check(true); return; } check(false); }
    class SyntheticUser {
        public $id=7; public $owner=true;
        public function isOwner($client) { return $this->owner; }
        public function clientsRelationPivot() { return new class {
            public function where($key,$value) { return $this; }
            public function first() { return new class {
                public function getPermissions() { return new class {
                    public function hasPermission($permission) { return false; }
                }; }
            }; }
        }; }
    }
    Capsule::$rows['mod_reliablesite_orders as o'] = [['o.hostingId'=>12,'h.userid'=>22,'rsServerId'=>123,'addonId'=>0,'userid'=>22,'domainstatus'=>'Active']];
    denied(function () { rs_instant_kvm_context('client',12); });
    CurrentUser::$user=new SyntheticUser(); CurrentUser::$client=(object)['id'=>22];
    check(rs_instant_kvm_context('client',12) === [123,'client:22']);
    CurrentUser::$client=(object)['id'=>23];
    denied(function () { rs_instant_kvm_context('client',12); });
    CurrentUser::$client=(object)['id'=>22];
    CurrentUser::$user->owner=false;
    denied(function () { rs_instant_kvm_context('client',12); });
    CurrentUser::$user->owner=true;
    Capsule::$rows['mod_reliablesite_orders as o'][0]['domainstatus']='Suspended';
    denied(function () { rs_instant_kvm_context('client',12); });
    CurrentUser::$admin=(object)['id'=>8,'roleid'=>4,'disabled'=>0];
    Capsule::$rows['tbladdonmodules']=[['module'=>'rspanel','setting'=>'access','value'=>'1,40']];
    denied(function () { rs_instant_kvm_context('admin',123); });
    Capsule::$rows['tbladdonmodules'][0]['value']='1,4';
    check(rs_instant_kvm_context('admin',123) === [123,'admin:8']);
    CurrentUser::$admin->disabled=1;
    denied(function () { rs_instant_kvm_context('admin',123); });
    denied(function () { rs_instant_kvm_context('admin','123evil'); });
    echo "PASS $count WHMCS adapter assertions (synthetic)\n";
}
