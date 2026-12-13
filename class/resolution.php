<?php
require_once __DIR__.'/ArkQualifierResolver.php';
require_once __DIR__.'/ArkErcStore.php';
final class SaResolution {
  public static function safeUrl(string $url): bool {
    $p=parse_url($url);
    return is_array($p)&&in_array(strtolower($p['scheme']??''),['https','http'],true)&&!empty($p['host'])&&!isset($p['user'])&&!isset($p['pass'])&&!preg_match('/[\x00-\x20\x7f\\\\]/',$url)&&filter_var($url,FILTER_VALIDATE_URL)!==false;
  }
  /** Recognize native PKP resolver bases, including historical rules that already contain ark:/NAAN/. */
  public static function pubidRoot(string $url, ?string $naan=null): ?string {
    if(!self::safeUrl($url))return null;
    $p=parse_url($url);
    if(isset($p['fragment']))return null;
    if(!preg_match('~^(.*/simpleark/resolve)(?:/(?:ark:/?(?:([0-9]+)(?:/)?)?)?)?/?$~D',$p['path']??'',$m))return null;
    $explicit=$m[2]??'';
    if(isset($p['query'])){
      // Also accept an administrator's native ?ark= prefix, but never
      // reinterpret unrelated query parameters or a complete object name.
      if(!preg_match('~/simpleark/resolve/?$~D',$p['path'])||!preg_match('~^ark=([^&]*)$~D',$p['query'],$q))return null;
      $prefix=urldecode($q[1]);
      if($prefix!==''&&!preg_match('~^ark:/?(?:([0-9]+)/?)?$~D',$prefix,$n))return null;
      $explicit=$n[1]??'';
    }
    if($naan!==null&&$explicit!==''&&$explicit!==$naan)return null;
    $pathAt=strpos($url,'/',strlen($p['scheme'])+3);
    if($pathAt===false)return null;
    return substr($url,0,$pathAt).$m[1].'/';
  }
  public static function pubidBase(string $url): bool {return self::pubidRoot($url)!==null;}
  private static function localeSegment(string $s): bool {
    return ArkQualifierResolver::language(rawurldecode($s),false)!==null;
  }
  /** Compare the whole installation/context path, allowing only an optional terminal locale. */
  public static function matchesBase(string $rule,string $binding): bool {
    $root=self::pubidRoot($rule);
    if($root===null||!self::safeUrl($binding))return false;
    $a=parse_url($root);$b=parse_url($binding);
    $port=static fn($p)=>$p['port']??(strtolower($p['scheme'])==='https'?443:80);
    if(strcasecmp($a['scheme'],$b['scheme'])!==0||strcasecmp($a['host'],$b['host'])!==0||$port($a)!==$port($b))return false;
    $ap=rtrim(substr($a['path'],0,-strlen('/simpleark/resolve/')),'/');
    if(!preg_match('~^(.+)/(?:article/view|issue/view|preprint/view|catalog/book)/[^/]+(?:/.*)?$~D',$b['path']??'',$m))return false;
    $bp=rtrim($m[1],'/');
    if($ap===$bp)return true;
    $as=explode('/',$ap);$bs=explode('/',$bp);
    $al=end($as);$bl=end($bs);
    // Never remove arbitrary path components or compare only host names.
    if(count($as)===count($bs)+1 && $bl!=='index.php' && self::localeSegment($al) && implode('/',array_slice($as,0,-1))===$bp)return true;
    if(count($bs)===count($as)+1 && $al!=='index.php' && self::localeSegment($bl) && implode('/',array_slice($bs,0,-1))===$ap)return true;
    return count($as)===count($bs)&&self::localeSegment($al)&&self::localeSegment($bl)&&implode('/',array_slice($as,0,-1))===implode('/',array_slice($bs,0,-1))
      // An explicit index.php/context prefix must survive removal of both locales.
      && preg_match('~/index\.php/[^/]+$~D',implode('/',array_slice($as,0,-1)))===1;
  }
  public static function primary(array $bindings): string {
    foreach($bindings as $elem=>$url)if(!str_starts_with((string)$elem,'.')&&is_string($url)&&self::safeUrl($url))return $url;
    return '';
  }
  public static function representation(array $bindings,string $suffix): string {
    if($suffix===''||!str_starts_with($suffix,'.')||str_contains($suffix,'/'))return '';
    $wanted=ArkQualifierResolver::parse($suffix,false);
    $matches=[];
    foreach($bindings as $elem=>$url){
      if(!str_starts_with((string)$elem,'.')||!is_string($url)||!self::safeUrl($url))continue;
      if($elem===$suffix)return $url;
      $have=ArkQualifierResolver::parse((string)$elem,false);
      $rank=0;
      if($wanted['language']!==null){
        if($have['language']===null)continue;
        $rank=ArkQualifierResolver::languageRank($wanted['language'],$have['language']);
        if($rank===null)continue;
      }
      if($wanted['selectors']!==$have['selectors'])continue;
      if($wanted['language']===null&&$have['language']!==null)continue;
      if(!$wanted['selectors']&&$wanted['language']===null)continue;
      $matches[]=[$rank,(string)$elem,$url];
    }
    sort($matches);if($matches)return $matches[0][2];
    return '';
  }
  public static function delegate(string $base,string $ark,array $query): string {
    preg_match('~^ark:/?([0-9]+)/~',$ark,$m);
    $root=self::pubidRoot($base,$m[1]??'');
    if($root===null)return '';
    // Use the native query parameter already supported by every -act
    // resolver and used by PKP's own bibliographic links. Preserve the whole
    // identifier and avoid path re-encoding or locale-router normalization.
    $params=['ark'=>$ark];
    if(($operation=ArkQualifierResolver::operation($query))!==null){
      $params[$operation]='1';
      foreach(['format','style','download'] as $key)if(isset($query[$key])&&is_string($query[$key])&&strlen($query[$key])<=128)$params[$key]=$query[$key];
    }
    return $root.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
  }
  /** Reject a redirect back to the same autonomous resolver on the same host. */
  public static function selfTarget(string $url,string $requestHost,string $script): bool {
    if(!self::safeUrl($url)||$requestHost===''||$script==='')return false;
    $target=parse_url($url);$origin=parse_url('https://'.$requestHost);
    if(!is_array($origin)||empty($origin['host'])||strcasecmp($target['host'],$origin['host'])!==0)return false;
    if(isset($origin['port'],$target['port'])&&$origin['port']!==$target['port'])return false;
    $dir=rtrim(dirname($script),'/');$path=rtrim(rawurldecode($target['path']??''),'/');
    return $dir!==''&&($path===$dir||str_starts_with($path,$dir.'/'));
  }
  /** Strip only recognized terminal language/format tokens for a flat rule. */
  public static function flatName(string $ark): string {
    while(preg_match('~^(ark:/?[0-9]+/.+)\.([^./]+)$~D',$ark,$m)){
      $p=ArkQualifierResolver::parse('.'.$m[2],false);
      if($p['language']===null&&!array_filter($p['selectors'],static fn($s)=>$s['kind']==='format'))break;
      $ark=$m[1];
    }
    return $ark;
  }
  /** Caller supplies rules ordered by priority,id and a read-only registry lookup.
   * The nearest registered object is authoritative; blocked names never fall through.
   * A context's exact binding selects its matching resolver before shoulder rules.
   */
  public static function select(string $ark,array $query,array $rules,callable $lookup,?array &$details=null): string {
    $details=null;
    if(!preg_match('~^ark:/?([0-9]+)/(.+)$~D',$ark,$parts))return '';
    $naan=$parts[1];$match=null;$seen=[];
    foreach(ArkQualifierResolver::candidates($ark) as $candidate=>$suffix){
      $key=preg_replace('~^ark:/?~','ark:',$candidate);
      if(isset($seen[$key]))continue;$seen[$key]=true;
      $row=$lookup($candidate);
      if($row['blocked'])return '';
      if($row['known']||$row['bindings']){$match=['id'=>$candidate,'suffix'=>$suffix,'bindings'=>$row['bindings']];break;}
    }
    $binding=self::primary($match['bindings']??[]);
    $plain=$match['id']??self::flatName($ark);
    $rest=preg_replace('~^ark:/?[0-9]+/~','',$plain);
    $specific=[];$general=[];
    foreach($rules as $r){
      $base=(string)$r['base_url'];$shoulder=(string)($r['shoulder']??'');
      if(!self::safeUrl($base))continue;
      // Reject an explicit PKP rule for a different authority, rather than treating it as flat.
      if(self::pubidBase($base)&&self::pubidRoot($base,$naan)===null)continue;
      if($binding!==''&&self::matchesBase($base,$binding))return self::delegate($base,$ark,$query);
      if($shoulder==='')$general[]=$base;
      elseif(strncasecmp($rest,$shoulder,strlen($shoulder))===0)$specific[]=$base;
    }
    // A configured shoulder rule takes precedence over a generic rule.
    $applicable=$specific[0]??$general[0]??'';
    // If the binding identifies a native PKP object, never send that ARK to
    // a different context merely because a shoulder matches. Keep the
    // original explicit-shoulder behavior for non-PKP destinations.
    $nativeBinding=$binding!==''&&preg_match('~^(.+)/(?:article/view|issue/view|preprint/view|catalog/book)/[^/]+(?:/.*)?$~D',parse_url($binding,PHP_URL_PATH)??'')===1;
    if($applicable!==''&&self::pubidBase($applicable)&&($binding===''||($specific&&!$nativeBinding)))return self::delegate($applicable,$ark,$query);
    $operation=ArkQualifierResolver::operation($query);
    if(in_array($operation,['erc','erc-support'],true)) {
      // Never substitute an ancestor's ERC record for the requested object.
      // A live, non-reserved ARK has metadata independently of its target URL.
      if(!$match || $match['suffix']!=='' )return '';
      $target=$binding;
      if($target==='' && $applicable!=='' && !self::pubidBase($applicable)) {
        $candidate=$applicable.$rest;
        if(self::safeUrl($candidate))$target=$candidate;
      }
      $details=['operation'=>$operation,'ark'=>$match['id'],'requestedArk'=>$ark,'target'=>$target?:null];
      return '';
    }
    if($match){
      // Autonomous registry knows explicit representation bindings, not editorial PKP relationships.
      if(in_array($operation,['all','formats','languages','versions','partof'],true)) {
        $representations=[];
        foreach($match['bindings'] as $elem=>$url){
          if(!str_starts_with((string)$elem,'.')||!is_string($url)||!self::safeUrl($url))continue;
          $parsed=ArkQualifierResolver::parse((string)$elem,false);
          $formats=[];foreach($parsed['selectors'] as $selector)if($selector['kind']==='format')$formats[]=$selector['value'];
          $representations[]=['qualifier'=>$elem,'formats'=>$formats,'language'=>$parsed['language'],'target'=>$url];
        }
        if(!$binding&&!$representations)return '';
        $details=['operation'=>$operation,'requestedArk'=>$ark,'ark'=>$match['id'],'target'=>$binding?:null,'scope'=>'registered-bindings'];
        if(in_array($operation,['all','formats'],true))$details['representations']=$representations;
        if($operation==='all')$details['inflexions']=array_merge(($binding||self::representation($match['bindings'],$match['suffix'])!=='')?['?','??']:[],['all','formats','languages']);
        if(in_array($operation,['all','languages'],true))$details['languages']=array_values(array_unique(array_filter(array_column($representations,'language'))));
        if(in_array($operation,['versions','partof'],true))$details['unsupported']=true;
        return '';
      }
      $target=self::representation($match['bindings'],$match['suffix']);
      if($target!=='')return $target;
      if($binding!=='')return $binding;
    }
    if($applicable!==''&&!self::pubidBase($applicable)){
      if(in_array(ArkQualifierResolver::operation($query),['erc','erc-support'],true))return '';
      // Flat rules retain the administrator's literal base (including separators).
      $target=$applicable.$rest;
      if(self::safeUrl($target))return $target;
    }
    return '';
  }
}

/** Public resolution never runs administrative migrations or API admission writes.
 * Read all candidate spellings in bounded indexed batches under one snapshot. */
final class SaResolutionRegistry {
  private PDO $db;
  private array $tables;
  public function __construct(PDO $db) {
    $this->db=$db;
    $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA busy_timeout=1000');
    $db->exec('PRAGMA query_only=ON');
    $this->tables=[];
    foreach($db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_ASSOC) as $row)$this->tables[$row['name']]=true;
    foreach(['issued','bindings','holds'] as $name)if(!isset($this->tables[$name]))throw new RuntimeException('Registry schema unavailable.');
  }
  private static function key(string $ark): string {return preg_replace('~^ark:/?~','ark:',$ark);}
  private function rows(string $table,string $column,array $ids,string $fields): array {
    if(!isset($this->tables[$table]))return [];
    $out=[];
    foreach(array_chunk($ids,400) as $chunk){
      $st=$this->db->prepare('SELECT '.$fields.' FROM '.$table.' WHERE '.$column.' IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
      $st->execute($chunk);
      foreach($st->fetchAll(PDO::FETCH_ASSOC) as $row)$out[]=$row;
    }
    return $out;
  }
  public function resolve(string $ark,array $query,string $naan,?array &$details=null): string {
    $this->db->exec('BEGIN');
    try {
      $ids=array_keys(ArkQualifierResolver::candidates($ark));
      $keys=array_values(array_unique(array_map([self::class,'key'],$ids)));
      $issued=[];$held=[];$history=[];$owners=[];$bindings=[];
      foreach($this->rows('issued','id',$ids,'id') as $r)$issued[self::key($r['id'])]=true;
      foreach($this->rows('holds','id',$ids,'id') as $r)$held[self::key($r['id'])]=true;
      foreach($this->rows('ark_history','ark',$keys,'ark') as $r)$history[self::key($r['ark'])]=true;
      foreach($this->rows('api_owners','ark',$keys,'ark,visibility') as $r)$owners[self::key($r['ark'])]=$r['visibility'];
      foreach($this->rows('bindings','id',$ids,'id,elem,val') as $r)$bindings[$r['id']][$r['elem']]=$r['val'];
      $rules=[];
      if(isset($this->tables['redirect_rules'])){
        // Older installations used only NAAN-wide rules.
        $cols=array_column($this->db->query('PRAGMA table_info(redirect_rules)')->fetchAll(PDO::FETCH_ASSOC),'name');
        $shoulder=in_array('shoulder',$cols,true)?'shoulder':"'' AS shoulder";
        $st=$this->db->prepare('SELECT '.$shoulder.',base_url FROM redirect_rules WHERE enabled=1 AND naan=? ORDER BY priority,id');
        $st->execute([$naan]);$rules=$st->fetchAll(PDO::FETCH_ASSOC);
      }
      $result=SaResolution::select($ark,$query,$rules,static function(string $id)use($issued,$held,$history,$owners,$bindings): array {
        $key=self::key($id);$alt=str_starts_with($id,'ark:/')?'ark:'.substr($id,5):'ark:/'.substr($id,4);
        $values=($bindings[$id]??[])+($bindings[$alt]??[]);ksort($values,SORT_STRING);
        $live=isset($issued[$key])||!empty($values);
        $known=$live||isset($held[$key])||isset($history[$key])||isset($owners[$key]);
        $blocked=isset($held[$key])||(($owners[$key]??null)==='reserved')||(!$live&&(isset($history[$key])||isset($owners[$key])));
        return ['known'=>$known,'blocked'=>$blocked,'bindings'=>$values];
      },$details);
      if($details!==null && in_array($details['operation'],['erc','erc-support'],true))
        $details['erc']=ArkErcStore::read($this->db,$details['ark']);
      $this->db->exec('COMMIT');return $result;
    }catch(Throwable $e){try{$this->db->exec('ROLLBACK');}catch(Throwable $ignored){}throw $e;}
  }
}
