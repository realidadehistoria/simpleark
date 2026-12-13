<?php
declare(strict_types=1);
class SimpleArk {
  private PDO $db;
  private array $cfg;
  private string $clientId='';
  private string $clientDigest='';
  private string $clientMode='resolve';
  public function __construct(array $cfg) {
    $this->cfg = $cfg;
    $this->db = new PDO('sqlite:' . $cfg['db_path']);
    $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $this->db->exec('PRAGMA busy_timeout=5000');
    require_once __DIR__.'/ArkErcStore.php';
    ArkErcStore::ensure($this->db);
    // Automatic additive migration; no changes to the existing ARK tables.
    $this->db->exec('CREATE TABLE IF NOT EXISTS api_access (id INTEGER PRIMARY KEY CHECK(id=1), token_hash TEXT NOT NULL, created_at TEXT NOT NULL)');
    $this->db->exec('CREATE TABLE IF NOT EXISTS api_requests (request_id TEXT PRIMARY KEY, params_hash TEXT NOT NULL, ark TEXT NOT NULL, created_at TEXT NOT NULL)');
    // One atomic additive migration. Normal resolver reads do not rewrite the registry.
    if (!$this->db->query("SELECT 1 FROM state WHERE key='sa_registry_migration_1'")->fetchColumn()) {
      $this->begin();
      try {
        if (!$this->db->query("SELECT 1 FROM state WHERE key='sa_registry_migration_1'")->fetchColumn()) {
          $this->db->exec("CREATE TABLE IF NOT EXISTS ark_history (ark TEXT PRIMARY KEY, first_seen TEXT NOT NULL)");
          foreach (['issued','bindings','holds'] as $table) {
            $normal="CASE WHEN substr(id,1,5)='ark:/' THEN 'ark:'||substr(id,6) ELSE id END";
            $this->db->exec("INSERT OR IGNORE INTO ark_history SELECT $normal,datetime('now') FROM $table");
            $new="CASE WHEN substr(NEW.id,1,5)='ark:/' THEN 'ark:'||substr(NEW.id,6) ELSE NEW.id END";
            $this->db->exec("CREATE TRIGGER IF NOT EXISTS sa_history_{$table}_insert AFTER INSERT ON $table BEGIN INSERT OR IGNORE INTO ark_history VALUES($new,datetime('now')); END");
            $this->db->exec("CREATE TRIGGER IF NOT EXISTS sa_history_{$table}_update AFTER UPDATE OF id ON $table BEGIN INSERT OR IGNORE INTO ark_history VALUES($new,datetime('now')); END");
          }
          $this->db->exec("CREATE TABLE IF NOT EXISTS api_clients (id TEXT PRIMARY KEY, name TEXT NOT NULL, token_hash TEXT NOT NULL UNIQUE, mode TEXT NOT NULL CHECK(mode IN ('mint','resolve')), active INTEGER NOT NULL DEFAULT 1)");
          $this->db->exec("CREATE TABLE IF NOT EXISTS api_owners (ark TEXT PRIMARY KEY, client_id TEXT NOT NULL, visibility TEXT NOT NULL CHECK(visibility IN ('reserved','public')), element TEXT)");
          $this->db->exec("INSERT INTO state(key,value) VALUES('sa_registry_migration_1','1')");
        }
        $this->commit();
      } catch (Throwable $e) {$this->rollback();throw $e;}
    }

  }
  private function begin(): void { $this->db->exec('BEGIN IMMEDIATE'); }
  private function commit(): void { $this->db->exec('COMMIT'); }
  private function rollback(): void { try {$this->db->exec('ROLLBACK');} catch (PDOException $ignored) {} }
  private function counter(): int {
    $v = $this->db->query('SELECT value FROM state WHERE key="counter"')->fetchColumn();
    return (int) $v;
  }
  private function setCounter(int $n): void {
    $st = $this->db->prepare('UPDATE state SET value=? WHERE key="counter"');
    $st->execute([$n]);
  }
  private array $alpha = ['0','1','2','3','4','5','6','7','8','9','A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z'];
  private function checkChar(string $body): string {
    $rad = count($this->alpha);
    $p = $rad - 1;
    $map = array_flip($this->alpha);
    $body = strtoupper($body);
    for ($i = 0, $len = strlen($body); $i < $len; $i++) {
      $c = $body[$i];
      if (!isset($map[$c])) continue;
      $code = $map[$c];
      $p = (($p + $code) * 2) % $rad;
    }
    $check = ($rad + 1 - $p) % $rad;
    return $this->alpha[$check];
  }
  private function checkDigit10(string $body): string {
  $alpha36 = ['0','1','2','3','4','5','6','7','8','9',
              'A','B','C','D','E','F','G','H','I','J',
              'K','L','M','N','O','P','Q','R','S','T',
              'U','V','W','X','Y','Z'];
  $map = array_flip($alpha36);
  $s = strtoupper($body);
  $digits = '';
  for ($i = 0, $len = strlen($s); $i < $len; $i++) {
    $c = $s[$i];
    if (!isset($map[$c])) continue;
    $digits .= str_pad((string)$map[$c], 2, '0', STR_PAD_LEFT);
  }
  $p = 10;
  for ($j = 0, $n = strlen($digits); $j < $n; $j++) {
    $d = (int)$digits[$j];
    $p = (2 * (($p + $d) % 10)) % 11;
  }
  $check = (11 - $p) % 10;
  return (string)$check;
}
  private function base36(int $n): string {
    $digits = '0123456789abcdefghijklmnopqrstuvwxyz';
    if ($n == 0) return '0';
    $s = '';
    while ($n > 0) {
      $s = $digits[$n % 36] . $s;
      $n = intdiv($n, 36);
    }
    return $s;
  }
  private function randomMixed(int $len): string {
    $chars = '0123456789bcdfghjkmnpqrstvwxz';
    $s = '';
    for ($i = 0; $i < $len; $i++) {
      $s .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $s;
  }
  private function makeSuffix(string $template, int $counter): string {
    if (in_array($template,['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'],true)) {
      $shoulder=(string)($this->cfg['shoulder']??($this->cfg['shoulders'][0]??''));
      $result=$this->apiSuffix($template,$shoulder,$counter);
      return substr($result,strlen($shoulder)); // arkFromSuffix adds the shoulder once.
    }
    if ($template === '.eN') {
      $body = 'e' . (string) $counter;
      return $body;
    }
    if ($template === '.eN5') {
      $num = (string) $counter;
      if (strlen($num) < 5) $num = str_pad($num, 5, '0', STR_PAD_LEFT);
      $body = 'e' . $num;
      return $body;
    }
    if ($template === '.zd' || $template === '.zdek') {
      $body = $this->base36($counter);
      if ($template === '.zdek') {
        $chk = $this->checkChar(strtoupper($body));
        return $body . $chk;
      }
      return $body;
    }
    if ($template === '.rdeedk') {
      $body = $this->randomMixed(7);
      $chk = $this->checkChar(strtoupper($body));
      return $body . $chk;
    }
if ($template === '.custom') {
  $pref = trim((string)($this->cfg['custom_prefix'] ?? ''));
  $mode = $this->cfg['custom_number_mode'] ?? 'sequential'; 
  if ($pref === '' || !preg_match('~^[A-Za-z0-9]{1,2}$~', $pref)) {
    throw new RuntimeException('Prefijo personalizado inválido (1–2 alfanuméricos).');
  }
  $seq = 0;
  try {
    $seqRaw = $this->db->query('SELECT value FROM state WHERE key="custom_seq"')->fetchColumn();
    if ($seqRaw !== false && $seqRaw !== null) $seq = (int)$seqRaw;
  } catch (\Throwable $e) {  }
  if ($mode === 'random') {
    $num = '';
    for ($i = 0; $i < 5; $i++) { $num .= (string) random_int(0, 9); }
  } else {
    if ($seq > 99999) {
      $num = '';
      for ($i = 0; $i < 5; $i++) { $num .= (string) random_int(0, 9); }
    } else {
      $num = str_pad((string)$seq, 5, '0', STR_PAD_LEFT);
      $seq++;
    }
  }
  $body = $pref . $num;
  $chk = $this->checkDigit10($body);

  if ($mode === 'sequential') {
    $st = $this->db->prepare('INSERT INTO state(key,value) VALUES("custom_seq",?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
    $st->execute([(string)$seq]);
  }
  return $body . $chk;
}
    throw new RuntimeException('Template no soportada');
  }
  private function arkFromSuffix(string $suffix): string {
    $naan = $this->cfg['naan'] ?? '';
    $shoulder = $this->cfg['shoulder'] ?? ($this->cfg['shoulders'][0] ?? '');
    $prefixMode = $this->cfg['prefix_mode'] ?? 'classic';
    if ($naan === '') return $suffix;
    $base = ($prefixMode === 'modern') ? "ark:{$naan}/" : "ark:/{$naan}/";
    if ($shoulder !== '') $base .= $shoulder;
    return $base . $suffix;
  }
  public function mint(int $count = 1): array {
    if (!preg_match('/^[0-9]+$/D',$this->apiNaan())) throw new InvalidArgumentException('NAAN not configured.');
    $shoulder=(string)($this->cfg['shoulder']??($this->cfg['shoulders'][0]??''));
    $style=(string)($this->cfg['template']??'.zdek');
    if ($shoulder!=='' && !preg_match(in_array($style,['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'],true)?'/^[a-km-np-z]{1,2}[1-9]$/D':'/^[a-km-z]+[1-9]$/D',$shoulder)) throw new InvalidArgumentException('Invalid local shoulder.');
    if ($count < 1) $count = 1;
    if ($count > 1000) $count = 1000;
    $tpl = $this->cfg['template'] ?? '.zdek';
    $this->begin();
    try {
      $n0 = $this->counter();
      $out = [];
      for ($i = 0; $i < $count; $i++) {
        $suffix = $this->makeSuffix($tpl, $n0 + $i + 1);
        $id = $this->arkFromSuffix($suffix);
        // Skip identifiers previously issued or imported, in either ARK spelling.
        $attempt = 0;
        while ($this->isReserved($id)) {
          if (++$attempt > 100000) throw new RuntimeException('No se encontró un identificador disponible.');
          $n0++;
          $suffix = $this->makeSuffix($tpl, $n0 + $i + 1);
          $id = $this->arkFromSuffix($suffix);
        }
        $st = $this->db->prepare('INSERT INTO issued(id,created_at) VALUES(?,datetime("now"))');
        $st->execute([$id]);
        $out[] = $id;
      }
      $this->setCounter($n0 + $count);
      $this->commit();
      return $out;
    } catch (Throwable $e) {
      $this->rollback();
      throw $e;
    }
  }
  /** A classic ARK and its modern representation reserve the same name. */
  private static function canonical(string $id): string {
    $id = trim($id);
    return strncasecmp($id, 'ark:/', 5) === 0 ? 'ark:' . substr($id, 5) : $id;
  }
  private function isReserved(string $id): bool {
    $value=self::canonical($id);
    $alternate = strncmp($value,'ark:',4)===0 ? 'ark:/'.substr($value,4) : $value;
    // Both representations can be checked through existing primary-key indexes.
    $sql='SELECT 1 FROM issued WHERE id IN (?,?)
          UNION SELECT 1 FROM bindings WHERE id IN (?,?)
          UNION SELECT 1 FROM holds WHERE id IN (?,?) LIMIT 1';
    if (preg_match('~^ark:/?[0-9]+/status$~iD',$id)) return true;
    $q=$this->db->prepare('SELECT 1 FROM ark_history WHERE ark=? UNION '.$sql);
    $q->execute([$value,$value,$alternate,$value,$alternate,$value,$alternate]);
    return (bool)$q->fetchColumn();
  }
  public function apiHasToken(): bool {
    return (bool)$this->db->query('SELECT 1 FROM api_access WHERE id=1')->fetchColumn();
  }
  public function apiRotateToken(): string {
    $token = bin2hex(random_bytes(32));
    $st = $this->db->prepare('INSERT INTO api_access(id,token_hash,created_at) VALUES(1,?,datetime("now")) ON CONFLICT(id) DO UPDATE SET token_hash=excluded.token_hash,created_at=excluded.created_at');
    $st->execute([hash('sha256',$token)]);
    return $token;
  }
  public function apiAuthorized(string $token): bool {
    $this->clientId='';$this->clientDigest='';
    if (strlen($token)!==64 || !ctype_xdigit($token)) return false;
    $digest=hash('sha256',$token);
    $q=$this->db->prepare('SELECT id,mode FROM api_clients WHERE token_hash=? AND active=1');$q->execute([$digest]);
    if ($row=$q->fetch(PDO::FETCH_ASSOC)) {$this->clientId=$row['id'];$this->clientMode=$row['mode'];$this->clientDigest=$digest;return true;}
    $hash=$this->db->query('SELECT token_hash FROM api_access WHERE id=1')->fetchColumn();
    if (is_string($hash)&&hash_equals($hash,$digest)) {$this->clientId='legacy';$this->clientMode='resolve';$this->clientDigest=$digest;return true;}
    return false;
  }
  // Recheck the credential while holding the SQLite write transaction. Rotation or
  // revocation cannot race a later mutation. Never retain the plaintext token.
  private function assertApiCredential(): void {
    if($this->clientId===''||$this->clientDigest==='')throw new RuntimeException('API credential unavailable.',401);
    if($this->clientId==='legacy'){
      $q=$this->db->prepare('SELECT token_hash FROM api_access WHERE id=1');$q->execute();
      $hash=$q->fetchColumn();
    }else{
      $q=$this->db->prepare('SELECT token_hash,mode FROM api_clients WHERE id=? AND active=1');$q->execute([$this->clientId]);
      $row=$q->fetch(PDO::FETCH_ASSOC);$hash=$row['token_hash']??null;
      if($row)$this->clientMode=$row['mode'];
    }
    if(!is_string($hash)||!hash_equals($hash,$this->clientDigest))throw new RuntimeException('API credential revoked.',401);
  }
  /** Authenticated admission only. Fixed-size counters, independent of token rotation. */
  public function apiAdmit(int $items): void {
    if($items<0||$items>500)throw new InvalidArgumentException('Invalid request size.');
    $this->begin();
    try {
      $this->assertApiCredential();
      $this->db->exec('CREATE TABLE IF NOT EXISTS api_rate_v2 (client_id TEXT PRIMARY KEY, minute INTEGER NOT NULL, calls INTEGER NOT NULL, hour INTEGER NOT NULL, items INTEGER NOT NULL)');
      $minute=intdiv(time(),60);$hour=intdiv(time(),3600);
      foreach([[$this->clientId,120,10000],['@global',600,50000]] as [$key,$callLimit,$itemLimit]){
        $q=$this->db->prepare('SELECT minute,calls,hour,items FROM api_rate_v2 WHERE client_id=?');$q->execute([$key]);$row=$q->fetch(PDO::FETCH_ASSOC);
        $calls=$row&&(int)$row['minute']===$minute?(int)$row['calls']:0;
        $used=$row&&(int)$row['hour']===$hour?(int)$row['items']:0;
        if($calls >= $callLimit || $used+$items > $itemLimit)throw new RuntimeException('API rate limit reached.',429);
        $q=$this->db->prepare('INSERT INTO api_rate_v2(client_id,minute,calls,hour,items) VALUES(?,?,?,?,?) ON CONFLICT(client_id) DO UPDATE SET minute=excluded.minute,calls=excluded.calls,hour=excluded.hour,items=excluded.items');
        $q->execute([$key,$minute,$calls+1,$hour,$used+$items]);
      }
      $this->commit();
    }catch(Throwable $e){$this->rollback();throw $e;}
  }
  public function apiClients(): array {return $this->db->query('SELECT id,name,mode,active FROM api_clients ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);}
  public function apiCreateClient(string $name,string $mode): string {
    $name=trim($name);if($name===''||strlen($name)>200||!in_array($mode,['mint','resolve'],true))throw new InvalidArgumentException('Invalid client.');
    $id=bin2hex(random_bytes(16));$token=bin2hex(random_bytes(32));
    $q=$this->db->prepare('INSERT INTO api_clients(id,name,token_hash,mode) VALUES(?,?,?,?)');$q->execute([$id,$name,hash('sha256',$token),$mode]);return $token;
  }
  public function apiChangeClient(string $id,bool $rotate): ?string {
    $token=bin2hex(random_bytes(32));
    $q=$this->db->prepare('UPDATE api_clients SET token_hash=?, active=? WHERE id=?');$q->execute([hash('sha256',$token),$rotate?1:0,$id]);
    if($q->rowCount()!==1)throw new InvalidArgumentException('Unknown client.');return $rotate?$token:null;
  }
  public function apiRevokeLegacy(): void {$this->db->exec('DELETE FROM api_access WHERE id=1');}
  public function apiMode(): string {return $this->clientMode;}
  public function apiIsLegacy(): bool {return $this->clientId==='legacy';}
  private function owner(string $ark): ?array {
    $q=$this->db->prepare('SELECT * FROM api_owners WHERE ark=?');$q->execute([self::canonical($ark)]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
  }
  public function knownName(string $ark): bool {return $this->isReserved($ark);}
  public function resolutionBlocked(string $ark): bool {
    $owner=$this->owner($ark);
    if ($owner && $owner['visibility']==='reserved') return true;
    $id=self::canonical($ark);$alt='ark:/'.substr($id,4);
    $q=$this->db->prepare('SELECT 1 FROM holds WHERE id IN (?,?) LIMIT 1');$q->execute([$id,$alt]);if($q->fetchColumn())return true;
    // A deleted identifier cannot fall through to a catch-all redirect.
    $q=$this->db->prepare('SELECT 1 FROM ark_history WHERE ark=? AND NOT EXISTS(SELECT 1 FROM issued WHERE id IN (?,?)) AND NOT EXISTS(SELECT 1 FROM bindings WHERE id IN (?,?))');$q->execute([$id,$id,$alt,$id,$alt]);return (bool)$q->fetchColumn();
  }
  private function claim(string $ark, string $url='', string $elem=''): void {
    if ($this->clientId==='') throw new RuntimeException('API client not authenticated.');
    $id=self::canonical($ark);$owner=$this->owner($id);
    if ($owner) {if($owner['client_id']!==$this->clientId)throw new InvalidArgumentException('ARK belongs to another API client.');
      $alt='ark:/'.substr($id,4);$q=$this->db->prepare('SELECT 1 FROM issued WHERE id IN (?,?) UNION SELECT 1 FROM bindings WHERE id IN (?,?) LIMIT 1');$q->execute([$id,$alt,$id,$alt]);if(!$q->fetchColumn())throw new InvalidArgumentException('ARK was retired.');return;}
    $oldElement=null;
    if ($this->isReserved($id)) {
      // Old single-token installations may recover ownership only from evidence.
      $alt='ark:/'.substr($id,4);
      $q=$this->db->prepare('SELECT 1 FROM api_requests WHERE ark IN (?,?) LIMIT 1');$q->execute([$id,$alt]);
      $oldMint=$this->clientId==='legacy' && (bool)$q->fetchColumn();
      $q=$this->db->prepare('SELECT 1 FROM bindings WHERE id IN (?,?) AND elem=? AND val=? LIMIT 1');$q->execute([$id,$alt,$elem,$url]);
      $oldBinding=$this->clientId==='legacy' && $url!=='' && (bool)$q->fetchColumn();
      if(!$oldMint&&!$oldBinding) throw new InvalidArgumentException('Existing ARK has no assigned client. Administrator must assign it explicitly.');
      if($oldBinding)$oldElement=$elem;
      elseif($oldMint){$q=$this->db->prepare("SELECT elem FROM bindings WHERE id IN (?,?) AND elem IN ('z OJS','z OMP','z OPS') ORDER BY elem LIMIT 1");$q->execute([$id,$alt]);$oldElement=$q->fetchColumn()?:null;}
    }
    $q=$this->db->prepare("INSERT INTO api_owners(ark,client_id,visibility,element) VALUES(?,?,'reserved',?)");$q->execute([$id,$this->clientId,$oldElement]);
  }
  // Explicit administrative migration; never infer which context owns historical names.
  public function apiAssignExisting(string $client,string $raw): void {
    $names=preg_split('/\s+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY);if(!$names||count($names)>1000)throw new InvalidArgumentException('Invalid ARK list.');
    $q=$this->db->prepare('SELECT 1 FROM api_clients WHERE id=?');$q->execute([$client]);if(!$q->fetchColumn())throw new InvalidArgumentException('Unknown client.');
    $this->begin();try {
      foreach($names as $name){
        $id=self::canonical($name);if(!preg_match('~^ark:'.preg_quote($this->apiNaan(),'~').'/[^\s?#]+$~D',$id)||!$this->isReserved($id)||$this->resolutionBlocked($id)&&!$this->owner($id))throw new InvalidArgumentException('Unknown or retired ARK.');
        $owner=$this->owner($id);if($owner&&$owner['client_id']!==$client&&$owner['client_id']!=='legacy')throw new InvalidArgumentException('ARK already assigned to another client.');
        if($owner&&$owner['client_id']===$client)continue;
        // Retain all existing bindings and visibility; administrator explicitly assigns ownership.
        $alt='ark:/'.substr($id,4);$q=$this->db->prepare('SELECT elem FROM bindings WHERE id IN (?,?) AND elem IN ("z OJS","z OMP","z OPS") ORDER BY elem LIMIT 1');$q->execute([$id,$alt]);$elem=$q->fetchColumn();
        $q=$this->db->prepare('INSERT INTO api_owners(ark,client_id,visibility,element) VALUES(?,?,?,?) ON CONFLICT(ark) DO UPDATE SET client_id=excluded.client_id');$q->execute([$id,$client,$elem!==false?'public':'reserved',$elem!==false?$elem:null]);
      }
      $this->commit();
    }catch(Throwable $e){$this->rollback();throw $e;}
  }
  private function setVisibility(string $ark, string $elem, string $url): void {
    $id=self::canonical($ark);$owner=$this->owner($id);$alt='ark:/'.substr($id,4);
    if($owner && $owner['element']!==null) {
      $q=$this->db->prepare('DELETE FROM bindings WHERE id IN (?,?) AND elem=?');$q->execute([$id,$alt,$owner['element']]);
    }
    if($url!==''&&$this->clientMode==='resolve') {
      $q=$this->db->prepare('SELECT id FROM issued WHERE id IN (?,?) LIMIT 1');$q->execute([$id,$alt]);$stored=$q->fetchColumn()?:$id;
      $q=$this->db->prepare('INSERT INTO bindings(id,elem,val) VALUES(?,?,?) ON CONFLICT(id,elem) DO UPDATE SET val=excluded.val');$q->execute([$stored,$elem,$url]);
    }
    // Public even in mint-only mode: public rules may delegate, but no binding is stored.
    $q=$this->db->prepare('UPDATE api_owners SET visibility=?,element=? WHERE ark=?');$q->execute([$url!==''?'public':'reserved',($url!==''&&$this->clientMode==='resolve')?$elem:null,$id]);
  }
  public function apiNaan(): string { return trim((string)($this->cfg['naan'] ?? '')); }
  /** Upserts follow the same issued/bindings semantics as the TSV importer. */
  public function apiImportBindings(array $rows, bool $sync=false): array {
    if (!$sync && $this->clientId!=='legacy') throw new InvalidArgumentException('Use sync with this credential.');
    if (count($rows)>500 || count($rows)===0) throw new InvalidArgumentException('Invalid bindings batch.');
    $naan = $this->apiNaan();
    if (!preg_match('/^[0-9]{5}$/D',$naan)) throw new RuntimeException('NAAN not configured.');
    $this->begin();
    try {
      $this->assertApiCredential();
      $deadline=microtime(true)+4;
      $stIssued=$this->db->prepare('INSERT OR IGNORE INTO issued(id,created_at) VALUES(?,datetime("now"))');
      $stBind=$this->db->prepare('INSERT INTO bindings(id,elem,val) VALUES(?,?,?) ON CONFLICT(id,elem) DO UPDATE SET val=excluded.val');
      foreach($rows as $row) {
        if(microtime(true)>$deadline)throw new RuntimeException('API synchronization time budget exhausted.',503);
        if (!is_array($row)) throw new InvalidArgumentException('Invalid binding.');
        // Accept the same 2/3 columns as the manual TSV import.
        if ($row===array_values($row)) { [$raw,$elem,$url] = count($row)===2 ? [$row[0],'z OJS',$row[1]] : array_pad($row,3,''); }
        else { $raw=$row['ark']??''; $elem=$row['element']??'z OJS'; $url=$row['url']??''; }
        if (!is_string($raw) || !preg_match('~^ark:/?([0-9]{5})/([^\s?#]{1,512})$~D',$raw,$m) || $m[1]!==$naan || strcasecmp($m[2],'status')===0) throw new InvalidArgumentException('Invalid ARK or NAAN.');
        if (!is_string($url) || (!$sync && $url==='') || ($url!=='' && (strlen($url)>2048 || !filter_var($url,FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)))) throw new InvalidArgumentException('Invalid URL.');
        if (!is_string($elem) || trim($elem)==='' || strlen($elem)>100 || preg_match('/[\x00-\x1F\x7F]/',$elem) || ($sync && !in_array($elem,['z OJS','z OMP','z OPS'],true))) throw new InvalidArgumentException('Invalid element.');
        $normalized=self::canonical($raw);
        // Reuse a previously imported classic spelling; do not create an alias row.
        $find=$this->db->prepare('SELECT id FROM issued WHERE id IN (?,?) LIMIT 1');
        $find->execute([$normalized,'ark:/'.substr($normalized,4)]);
        $previous=$find->fetchColumn();
        $id=is_string($previous)?$previous:$normalized;
        $this->claim($id,$url,trim($elem));
        $stIssued->execute([$id]);
        $this->setVisibility($id,trim($elem),$url);
      }
      $this->commit();
      return ['imported'=>count($rows)];
    } catch (Throwable $e) { $this->rollback(); throw $e; }
  }
  /** PubID styles reproduce the plugin's published alphabet/control algorithms. */
  private function apiSuffix(string $style,string $shoulder,int $seq): string {
    $alphabet='0123456789abcdefghijkmnpqrstuvwxyz';
    $base=strlen($alphabet);
    if ($style==='opaqueRand7cc') {
      $body='';for($i=0;$i<7;$i++) $body.=$alphabet[random_int(0,$base-1)];
    } elseif ($style==='numRand5cd') $body=str_pad((string)random_int(0,99999),5,'0',STR_PAD_LEFT);
    elseif ($style==='numSeq5cd') {
      if($seq>99999) throw new RuntimeException('Numeric sequence exhausted.');
      $body=str_pad((string)$seq,5,'0',STR_PAD_LEFT);
    } else {
      if($seq>=pow($base,5)) throw new RuntimeException('Alphanumeric sequence exhausted.');
      $body='';for($i=0;$i<5;$i++){$body=$alphabet[$seq%$base].$body;$seq=intdiv($seq,$base);}
    }
    $input=$shoulder.$body;$sum=0;
    for($i=0;$i<strlen($input);$i++){
      $pos=strpos($alphabet,$input[$i]);if($pos===false) throw new InvalidArgumentException('Invalid shoulder.');
      $sum+=$pos*($i+1);
    }
    $check=$style==='opaqueRand7cc' ? $alphabet[($base-($sum%$base))%$base] : (string)((10-($sum%10))%10);
    return $shoulder.$body.$check;
  }
  /** Atomic mint with replay protection, optional shoulder/style and canonical binding. */
  public function apiMint(array $input): array {
    $naan=$this->apiNaan();
    if (!preg_match('/^[0-9]{5}$/D',$naan)) throw new RuntimeException('NAAN not configured.');
    if (!is_string($input['style']??null) || !is_string($input['shoulder']??null)) throw new InvalidArgumentException('Explicit style and shoulder required.');
    $style=$input['style'];
    $allowed=['.eN','.eN5','.zd','.zdek','.rdeedk','alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'];
    if(!in_array($style,$allowed,true)) throw new InvalidArgumentException('Invalid mint style.');
    $shoulder=$input['shoulder'];
    if(strlen($shoulder)>100)throw new InvalidArgumentException('Invalid shoulder.');
    if($shoulder!=='' && !preg_match(in_array($style,['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'],true) ? '/^[a-km-np-z]{1,2}[1-9]$/D' : '/^[a-km-z]+[1-9]$/D',$shoulder)) throw new InvalidArgumentException('Invalid shoulder.');
    if(isset($input['request_id'])&&!is_string($input['request_id']))throw new InvalidArgumentException('Invalid field.');
    $requestId=(string)($input['request_id']??'');
    if(!preg_match('/^[A-Za-z0-9._:-]{12,160}$/D',$requestId)) throw new InvalidArgumentException('Invalid request_id.');
    if(isset($input['object_type'])&&!is_string($input['object_type']))throw new InvalidArgumentException('Invalid field.');
    $objectType=(string)($input['object_type']??'other');
    if(!in_array($objectType,['article','issue','chapter','monograph','preprint','conference','other'],true)) throw new InvalidArgumentException('Invalid object type.');
    if(isset($input['url'])&&!is_string($input['url']))throw new InvalidArgumentException('Invalid field.');
    $url=(string)($input['url']??'');
    if($url!=='' && (strlen($url)>2048 || !filter_var($url,FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true))) throw new InvalidArgumentException('Invalid URL.');
    $paramsHash=hash('sha256',json_encode([$naan,$style,$shoulder,$objectType,$url],JSON_UNESCAPED_SLASHES));
    if ($this->clientId==='') throw new RuntimeException('API client not authenticated.');
    if ($this->clientId!=='legacy') $requestId=hash('sha256',$this->clientId.':'.$requestId);
    $this->begin();
    try {
      $this->assertApiCredential();
      $deadline=microtime(true)+2;
      $q=$this->db->prepare('SELECT ark,params_hash FROM api_requests WHERE request_id=?');$q->execute([$requestId]);$prior=$q->fetch(PDO::FETCH_ASSOC);
      if($prior){
        $existingOwner=$this->owner($prior['ark']);if($existingOwner&&$existingOwner['client_id']!==$this->clientId)throw new InvalidArgumentException('ARK belongs to another client.');
        if(!hash_equals($prior['params_hash'],$paramsHash)) throw new RuntimeException('Request identifier used with different parameters.',409);
        if(!$existingOwner && $this->clientId!=='legacy')throw new RuntimeException('ARK ownership unavailable.',409);
        $id=self::canonical($prior['ark']);$q=$this->db->prepare('SELECT 1 FROM issued WHERE id IN (?,?)');$q->execute([$id,'ark:/'.substr($id,4)]);
        if(!$q->fetchColumn())throw new RuntimeException('ARK was retired.',409);
        $this->commit();return ['ark'=>$prior['ark'],'reused'=>true];
      }
      $pubStyles=['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'];
      $isPub=in_array($style,$pubStyles,true);
      $tpl=$style==='configured'?(string)($this->cfg['template']??'.zdek'):$style;
      $counter=$this->counter();
      $seqKey='api_'.($isPub && $style==='numSeq5cd'?'num':($isPub&&$style==='alphaSeq5cd'?'alpha':'legacy'));
      $seq=0;
      if($isPub){$q=$this->db->prepare('SELECT value FROM state WHERE key=?');$q->execute([$seqKey]);$seq=(int)($q->fetchColumn()?:0);}
      $id='';
      for($attempt=0;$attempt<100000;$attempt++) {
        if(microtime(true)>$deadline)throw new RuntimeException('API mint time budget exhausted.',503);
        if($isPub){$suffix=$this->apiSuffix($style,$shoulder,$seq);if(in_array($style,['alphaSeq5cd','numSeq5cd'],true)) $seq++;}
        else {
          $counter++;
          $suffix=$shoulder.$this->makeSuffix($tpl,$counter);
        }
        $id='ark:'.$naan.'/'.$suffix;
        if(!$this->isReserved($id)) break;
        $id='';
      }
      if($id==='') throw new RuntimeException('Unable to mint unique ARK.');
      $this->claim($id);
      $q=$this->db->prepare('INSERT INTO issued(id,created_at) VALUES(?,datetime("now"))');$q->execute([$id]);
      if(!$isPub) $this->setCounter($counter);
      elseif(in_array($style,['alphaSeq5cd','numSeq5cd'],true)){
        $q=$this->db->prepare('INSERT INTO state(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');$q->execute([$seqKey,(string)$seq]);
      }
      $this->setVisibility($id,'z '.($objectType==='preprint'?'OPS':(in_array($objectType,['monograph','chapter'],true)?'OMP':'OJS')),$url);
      $q=$this->db->prepare('INSERT INTO api_requests(request_id,params_hash,ark,created_at) VALUES(?,?,?,datetime("now"))');$q->execute([$requestId,$paramsHash,$id]);
      $this->commit();return ['ark'=>$id,'reused'=>false];
    } catch(Throwable $e){$this->rollback();throw $e;}
  }
  public function validate(string $id): array {
    $tpl = $this->cfg['template'] ?? '.zdek';
    $suffix = $id;
    if (strpos($id, 'ark:') === 0) {
      $parts = explode('/', $id, 3);
      $suffix = $parts[count($parts) - 1];
    } elseif (strpos($id, 'ark:/') === 0) {
      $parts = explode('/', $id, 3);
      $suffix = $parts[count($parts) - 1];
    }
    if (($pos = strrpos($suffix, '/')) !== false) $suffix = substr($suffix, $pos + 1);
    $s = strtoupper($suffix);
    if (in_array($tpl,['alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'],true)) {
      $coreLen=$tpl==='opaqueRand7cc'?8:6;
      $name=substr($id,strrpos($id,'/')!==false?strrpos($id,'/')+1:0);
      if(strlen($name)<$coreLen) return ['ok'=>false,'reason'=>'longitud'];
      $shoulder=substr($name,0,strlen($name)-$coreLen);
      if($shoulder!=='' && !preg_match('/^[a-km-np-z]{1,2}[1-9]$/D',$shoulder))return ['ok'=>false,'reason'=>'hombro'];
      $part=substr($name,-$coreLen);
      $body=substr($part,0,-1);$actual=substr($part,-1);
      $alphabet='0123456789abcdefghijkmnpqrstuvwxyz';
      if(!preg_match($tpl==='opaqueRand7cc'?'/^[0-9a-km-np-z]{7}$/D':(in_array($tpl,['numSeq5cd','numRand5cd'],true)?'/^[0-9]{5}$/D':'/^[0-9a-km-np-z]{5}$/D'),$body))return ['ok'=>false,'reason'=>'alfabeto'];
      $input=$shoulder.$body;$sum=0;
      for($i=0;$i<strlen($input);$i++){$pos=strpos($alphabet,$input[$i]);if($pos===false)return ['ok'=>false];$sum+=$pos*($i+1);}
      $base=strlen($alphabet);
      $expected=$tpl==='opaqueRand7cc'?$alphabet[($base-($sum%$base))%$base]:(string)((10-($sum%10))%10);
      return ['ok'=>$actual===$expected,'expected'=>$expected,'got'=>$actual];
    }
    if ($tpl === '.eN') {
      return ['ok' => (bool) preg_match('~^E[0-9]+$~', $s)];
    }
    if ($tpl === '.eN5') {
      return ['ok' => (bool) preg_match('~^E[0-9]{5,}$~', $s)];
    }
    if ($tpl === '.zd') {
      return ['ok' => (bool) preg_match('~^[0-9A-Z]+$~', $s)];
    }
    if ($tpl === '.zdek' || $tpl === '.rdeedk') {
      if (!preg_match('~^[0-9A-Z]+$~', $s)) return ['ok' => false, 'reason' => 'alfabeto'];
      if (strlen($s) < 2) return ['ok' => false, 'reason' => 'longitud'];
      $body = substr($s, 0, -1);
      $chk = substr($s, -1);
      $exp = $this->checkChar($body);
      return ['ok' => $chk === $exp, 'expected' => $exp, 'got' => $chk];
    }
if ($tpl === '.custom') {
  $s = $suffix; 
  if (!preg_match('~^[A-Za-z0-9]{1,2}[0-9]{5}[0-9]$~', $s)) {
    return ['ok' => false, 'reason' => 'formato'];
  }
  $body = substr($s, 0, -1);
  $chk  = substr($s, -1);
  $exp  = $this->checkDigit10($body); 
  return ['ok' => $chk === $exp, 'expected' => $exp, 'got' => $chk];
}
    return ['ok' => false, 'reason' => 'template'];
  }
  public function bind(string $id, string $elem, ?string $val, string $mode = 'set'): bool {
    $mode = strtolower($mode);
    if ($mode === 'delete') {
      $st = $this->db->prepare('DELETE FROM bindings WHERE id=? AND elem=?');
      return $st->execute([$id, $elem]);
    }
    $st = $this->db->prepare('INSERT INTO bindings(id,elem,val) VALUES(?,?,?) ON CONFLICT(id,elem) DO UPDATE SET val=excluded.val');
    return $st->execute([$id, $elem, $val]);
  }
  public function fetch(string $id): array {
    $st = $this->db->prepare('SELECT elem,val FROM bindings WHERE id=? ORDER BY elem');
    $st->execute([$id]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $r) {
      $map[$r['elem']] = $r['val'];
    }
    return $map;
  }
  public function hold(string $id, bool $on): bool {
    if ($on) {
      $st = $this->db->prepare('INSERT OR IGNORE INTO holds(id) VALUES(?)');
      return $st->execute([$id]);
    } else {
      $st = $this->db->prepare('DELETE FROM holds WHERE id=?');
      return $st->execute([$id]);
    }
  }
}