<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */

final class ArkNaanPolicy {
    public static function parse(array $json): array {
        $policy=$json['policy'] ?? $json['properties']['na_policy']['policy'] ?? $json['na_policy']['policy'] ?? null;
        if (is_string($policy)) {
            // Legacy registry records use comma-separated codes or literal text.
            $policy=preg_match('/^\s*[A-Z]{2}(?:\s*,\s*[A-Z]{2})+\s*$/D',$policy) ? preg_split('/\s*,\s*/',trim($policy)) : [$policy];
        }
        if (!is_array($policy)) return [];
        return array_values(array_unique(array_filter(array_map(static fn($v)=>is_string($v)?trim($v):'',array_slice($policy,0,100)),static fn($v)=>$v!=='' && strlen($v)<=4096)));
    }
    public static function lookup(string $ark, string $dbPath): array {
        if (!preg_match('~^ark:/?([A-Za-z0-9]{1,32})/~D',$ark,$m)) return ['source'=>'','policy'=>[],'status'=>'unavailable'];
        $naan=$m[1]; $source='https://arks.org/ark:'.$naan;
        $result=['source'=>$source,'policy'=>[],'status'=>'unavailable'];
        // Private local cache, shared by contexts with the same NAAN. No remote
        // request at all from ordinary ARK redirections or citation generation.
        $dir=$dbPath!==''&&is_file($dbPath)?dirname($dbPath):'';
        $dir=$dir!=='' && is_dir($dir) ? $dir.'/simpleark-naan-policy' : '';
        if ($dir!=='' && !is_dir($dir)) @mkdir($dir,0700,true);
        $file=$dir!=='' && is_dir($dir) ? $dir.'/'.hash('sha256',$naan).'.json' : '';
        $saved=$file!=='' && is_file($file) ? json_decode((string)@file_get_contents($file),true) : null;
        if (is_array($saved) && isset($saved['retryUntil']) && $saved['retryUntil']>time() && is_array($saved['result']??null)) return $saved['result'];
        $lock=$file!=='' ? @fopen($file.'.lock','c') : false;
        if (!$lock) return is_array($saved['result']??null)?$saved['result']:$result;
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return is_array($saved['result']??null)?$saved['result']:$result; }
        try {
            // Fixed official endpoint, same alternate spelling and bounded JSON as PubID.
            [$status,$json]=self::fetch($source);
            if (in_array($status,[301,302,303,307,308,404],true)) {
                [$status,$json]=self::fetch('https://arks.org/ark:/'.$naan);
                if ($status===200) $result['source']='https://arks.org/ark:/'.$naan;
            }
            if ($status===200 && is_array($json)) {
                $result['policy']=self::parse($json);
                $result['status']=$result['policy']?'available':'notReported';
                $result['retrievedAt']=gmdate('c');
            }
        } catch (\Throwable $e) { /* Service remains available independently of the registry. */ }
        if ($result['status']==='unavailable' && !empty($saved['result']['policy'])) {
            $result=$saved['result']; $result['status']='stale';
        }
        if ($file!=='') {
            $ttl=in_array($result['status'],['available','notReported'],true)?86400:600;
            $temp=@tempnam($dir,'policy-');
            if ($temp!==false) { @chmod($temp,0600); if (@file_put_contents($temp,json_encode(['retryUntil'=>time()+$ttl,'result'=>$result],JSON_INVALID_UTF8_SUBSTITUTE))!==false) @rename($temp,$file); else @unlink($temp); }
        }
        if ($lock) { flock($lock,LOCK_UN); fclose($lock); }
        return $result;
    }
    /** Bounded TLS transport; never follows redirects to arbitrary hosts. */
    private static function fetch(string $url): array {
        $context=stream_context_create(['http'=>['method'=>'GET','header'=>"Accept: application/json\r\nConnection: close\r\n",'timeout'=>2,'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>true], 'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]]);
        $stream=@fopen($url,'rb',false,$context);
        if(!$stream)return [0,null];
        try {
            $meta=stream_get_meta_data($stream); $status=0;
            foreach((array)($meta['wrapper_data']??[]) as $line) if(preg_match('~^HTTP/\S+ (\d{3})~',$line,$m))$status=(int)$m[1];
            if($status!==200)return [$status,null];
            $body='';$deadline=microtime(true)+3;
            while(!feof($stream)&&strlen($body)<=262144&&microtime(true)<$deadline) {
                $chunk=fread($stream,8192);if($chunk===false||$chunk==='')break;$body.=$chunk;
            }
            if(strlen($body)>262144||!feof($stream))return [$status,null];
            return [$status,json_decode($body,true)];
        } finally { fclose($stream); }
    }
}
