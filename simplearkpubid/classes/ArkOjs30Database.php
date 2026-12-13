<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. GPL-2.0-only.
 * OJS 3.0 ships ADOdb, not Illuminate. Small private PDO adapter for the
 * fixed queries of PubID. No framework, schema changes, or global connection.
 */
final class ArkOjs30Database {
    private static $connection;
    public static function connection() {
        if (!self::$connection) {
            $driver=strtolower((string)Config::getVar('database','driver'));
            if (strpos($driver,'postgres')===0 || $driver==='pgsql') $driver='pgsql';
            elseif (in_array($driver,['mysql','mysqli','mysqlt'],true)) $driver='mysql';
            else throw new RuntimeException('Unsupported database driver for Simple ARK.',503);
            $name=(string)Config::getVar('database','name');
            $host=(string)Config::getVar('database','host');
            $port=(string)Config::getVar('database','port');
            $socket=(string)Config::getVar('database','unix_socket');
            $charset=strtolower((string)Config::getVar('i18n','connection_charset'));
            $charset=in_array($charset,['latin1','utf8','utf8mb4'],true)?$charset:'utf8';
            if ($driver==='mysql' && $socket!=='') $dsn='mysql:unix_socket='.$socket.';dbname='.$name.';charset='.$charset;
            else $dsn=$driver.':host='.$host.($port!==''?';port='.$port:'').';dbname='.$name.($driver==='mysql'?';charset='.$charset:'');
            if (!class_exists('PDO') || !in_array($driver,PDO::getAvailableDrivers(),true)) throw new RuntimeException('Required PDO database driver unavailable.',503);
            $pdo=new PDO($dsn,Config::getVar('database','username'),Config::getVar('database','password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_OBJ,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_EMULATE_PREPARES=>false]);
            self::$connection=new ArkOjs30Connection($pdo);
        }
        return self::$connection;
    }
    public static function table($table) {return self::connection()->table($table);}
    public static function raw($value) {return new ArkOjs30Raw($value);}
    public static function select($sql,$bindings=[]) {return self::connection()->select($sql,$bindings);}
    public static function transaction($callback,$attempts=1) {
        // Do not replay remote mint operations after an uncertain commit.
        try {return self::connection()->transaction($callback);} finally {self::flushCaches();}
    }
    public static function flushCaches() {
        if (self::connection()->transactionLevel()!==0) return;
        if (class_exists('DAORegistry')) {
            DAORegistry::getDAO('IssueDAO')->flushCache();
            DAORegistry::getDAO('ArticleDAO')->flushCache();
        }
    }
}
final class ArkOjs30Connection {
    private $pdo;
    public function __construct($pdo){$this->pdo=$pdo;}
    public function getPdo(){return $this->pdo;}
    public function transactionLevel(){return $this->pdo->inTransaction()?1:0;}
    public function table($table){return new ArkOjs30Query($this,$table);}
    public function run($sql,$bindings){$s=$this->pdo->prepare($sql); foreach(array_values($bindings) as $i=>$v) $s->bindValue($i+1,$v,$v===null?PDO::PARAM_NULL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)); $s->execute(); return $s;}
    public function select($sql,$bindings=[]){$s=$this->run($sql,$bindings);$rows=$s->fetchAll(PDO::FETCH_OBJ);$s->closeCursor();return $rows;}
    public function transaction($callback){
        if($this->pdo->inTransaction()) return $callback();
        if(!$this->pdo->beginTransaction()) throw new RuntimeException('Unable to start ARK transaction.',503);
        try {$value=$callback(); if(!$this->pdo->commit()) throw new RuntimeException('Unable to commit ARK transaction.',503);return $value;}
        catch(Exception $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
final class ArkOjs30Raw {public $sql;public function __construct($sql){$this->sql=$sql;}}
/** Only internally selected table/column names; all dynamic values bound. */
final class ArkOjs30Query {
    private $db;private $table;private $joins=[];private $conditions=[];private $orders=[];private $unique=false;private $lock=false;
    public function __construct($db,$table=''){$this->db=$db;$this->table=$table;}
    private function ident($value){
        if($value instanceof ArkOjs30Raw)return $value->sql;
        if($value==='*')return '*';
        if(!is_string($value)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?(?: as [A-Za-z_][A-Za-z0-9_]*)?$/Di',$value))throw new InvalidArgumentException('Invalid internal SQL identifier.');
        return $value;
    }
    private function op($op){if(!in_array($op,['=','<>','!=','>','<','>=','<='],true))throw new InvalidArgumentException('Invalid internal SQL operator.');return $op;}
    private function add($sql,$bindings=[],$bool='AND'){$this->conditions[]=[$bool,$sql,$bindings];return $this;}
    private function condition($column,$op=null,$value=null,$bool='AND',$count=3){
        if($column instanceof Closure){$q=new self($this->db);$column($q);list($sql,$bindings)=$q->conditionsSql();if($sql!=='')$this->add('('.$sql.')',$bindings,$bool);return $this;}
        if(is_array($column)){foreach($column as $k=>$v)$this->condition($k,'=',$v,$bool);return $this;}
        if($count===2){$value=$op;$op='=';}
        return $this->add($this->ident($column).' '.$this->op($op).' ?',[$value],$bool);
    }
    public function where($column,$op=null,$value=null){return $this->condition($column,$op,$value,'AND',func_num_args());}
    public function orWhere($column,$op=null,$value=null){return $this->condition($column,$op,$value,'OR',func_num_args());}
    public function whereRaw($sql,$bindings=[]){return $this->add($sql,$bindings);}
    public function whereNull($column){return $this->add($this->ident($column).' IS NULL');}
    public function whereNotNull($column){return $this->add($this->ident($column).' IS NOT NULL');}
    public function whereIn($column,$values){return $values?$this->add($this->ident($column).' IN ('.implode(',',array_fill(0,count($values),'?')).')',array_values($values)):$this->add('1=0');}
    public function on($left,$op,$right){return $this->add($this->ident($left).' '.$this->op($op).' '.$this->ident($right));}
    private function addJoin($type,$table,$left,$op=null,$right=null){$q=new self($this->db);if($left instanceof Closure)$left($q);else $q->on($left,$op,$right);list($sql,$bindings)=$q->conditionsSql();if($sql==='')throw new RuntimeException('Empty join.');$this->joins[]=[$type.' '.$this->ident($table).' ON '.$sql,$bindings];return $this;}
    public function join($table,$left,$op=null,$right=null){return $this->addJoin('JOIN',$table,$left,$op,$right);}
    public function leftJoin($table,$left,$op=null,$right=null){return $this->addJoin('LEFT JOIN',$table,$left,$op,$right);}
    public function orderBy($column){$this->orders[]=$this->ident($column).' ASC';return $this;}
    public function distinct(){$this->unique=true;return $this;}
    public function lockForUpdate(){$this->lock=true;return $this;}
    public function useWritePdo(){return $this;}
    private function conditionsSql(){ $sql='';$bindings=[];foreach($this->conditions as $c){$sql.=($sql===''?'':' '.$c[0].' ').$c[1];$bindings=array_merge($bindings,$c[2]);}return [$sql,$bindings];}
    private function selectSql($columns,$limit=false){$sql='SELECT '.($this->unique?'DISTINCT ':'').implode(',',array_map([$this,'ident'],$columns)).' FROM '.$this->ident($this->table);$bindings=[];foreach($this->joins as $j){$sql.=' '.$j[0];$bindings=array_merge($bindings,$j[1]);}list($where,$args)=$this->conditionsSql();if($where!=='')$sql.=' WHERE '.$where;$bindings=array_merge($bindings,$args);if($this->orders)$sql.=' ORDER BY '.implode(',',$this->orders);if($limit)$sql.=' LIMIT 1';if($this->lock)$sql.=' FOR UPDATE';return [$sql,$bindings];}
    public function get($columns=['*']){list($sql,$bindings)=$this->selectSql($columns);return $this->db->select($sql,$bindings);}
    public function first($columns=['*']){list($sql,$bindings)=$this->selectSql($columns,true);$rows=$this->db->select($sql,$bindings);return $rows?reset($rows):null;}
    public function pluck($column){$rows=$this->get([$column]);$values=[];foreach($rows as $r){$a=(array)$r;$values[]=reset($a);}return $values;}
    public function value($column){$row=$this->first([$column]);if(!$row)return null;$a=(array)$row;return reset($a);}
    public function exists(){return $this->first()!==null;}
    public function delete(){list($where,$args)=$this->conditionsSql();if($where===''||$this->joins)throw new RuntimeException('Unscoped delete denied.');$s=$this->db->run('DELETE FROM '.$this->ident($this->table).' WHERE '.$where,$args);return $s->rowCount();}
    public function updateOrInsert($key,$values){
        // All writers already hold the installation mutex. Retain original keys.
        if(!$key||!$values||$this->joins)throw new RuntimeException('Unscoped write denied.');
        $query=new self($this->db,$this->table);$query->where($key);if($this->db->transactionLevel())$query->lockForUpdate();
        if($query->exists()){
            list($where,$args)=$query->conditionsSql();$set=[];foreach($values as $k=>$v)$set[]=$this->ident($k).'=?';
            $this->db->run('UPDATE '.$this->ident($this->table).' SET '.implode(',',$set).' WHERE '.$where,array_merge(array_values($values),$args));
        }else{$row=array_merge($key,$values);$this->db->run('INSERT INTO '.$this->ident($this->table).' ('.implode(',',array_map([$this,'ident'],array_keys($row))).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')',array_values($row));}return true;
    }
}
