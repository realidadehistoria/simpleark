<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
final class ArkNaanPolicy {
    public static function parse( $json) {
        $policy=(isset($json['policy']) ? $json['policy'] : (isset($json['properties']['na_policy']['policy']) ? $json['properties']['na_policy']['policy'] : (isset($json['na_policy']['policy']) ? $json['na_policy']['policy'] : null)));
        if (is_string($policy)) {
            // Legacy registry records use comma-separated codes or literal text.
            $policy=preg_match('/^\s*[A-Z]{2}(?:\s*,\s*[A-Z]{2})+\s*$/D',$policy) ? preg_split('/\s*,\s*/',trim($policy)) : [$policy];
        }
        if (!is_array($policy)) return [];
        return array_values(array_unique(array_filter(array_map(static function($v){return is_string($v)?trim($v):'';},array_slice($policy,0,100)),static function($v){return $v!=='' && strlen($v)<=4096;})));
    }
    public static function lookup( $ark) {
        if (!preg_match('~^ark:/?([A-Za-z0-9]{1,32})/~D',$ark,$m)) return ['source'=>'','policy'=>[],'status'=>'unavailable'];
        $naan=$m[1]; $source='https://arks.org/ark:'.$naan;
        $result=['source'=>$source,'policy'=>[],'status'=>'unavailable'];
        // Private local cache, shared by contexts with the same NAAN. No remote
        // request at all from ordinary ARK redirections or citation generation.
        $dir=rtrim((string)Config::getVar('files','files_dir'),'/');
        $dir=$dir!=='' && is_dir($dir) ? $dir.'/simpleark-naan-policy' : '';
        if ($dir!=='' && !is_dir($dir)) @mkdir($dir,0700,true);
        $file=$dir!=='' && is_dir($dir) ? $dir.'/'.hash('sha256',$naan).'.json' : '';
        $saved=$file!=='' && is_file($file) ? json_decode((string)@file_get_contents($file),true) : null;
        if (is_array($saved) && isset($saved['retryUntil']) && $saved['retryUntil']>time() && is_array((isset($saved['result']) ? $saved['result'] : null))) return $saved['result'];
        $lock=$file!=='' ? @fopen($file.'.lock','c') : false;
        if ($lock && !flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return is_array((isset($saved['result']) ? $saved['result'] : null))?$saved['result']:$result; }
        try {
            // Fixed official endpoint only, TLS verified, no redirects to arbitrary hosts.
            list($code,$bytes)=self::fetch($source);
            if(in_array($code,[301,302,303,307,308,404],true)) {
                $alternate='https://arks.org/ark:/'.$naan;
                list($code,$bytes)=self::fetch($alternate);
                if($code===200) $result['source']=$alternate;
            }
            if($code===200 && is_array($json=json_decode($bytes,true))) {
                $result['policy']=self::parse($json);
                $result['status']=$result['policy']?'available':'notReported';
                $result['retrievedAt']=gmdate('c');
            }
        } catch (\Exception $e) { /* Service remains available independently of the registry. */ }
        if ($result['status']==='unavailable' && !empty($saved['result']['policy'])) {
            $result=$saved['result']; $result['status']='stale';
        }
        if ($file!=='') {
            $ttl=in_array($result['status'],['available','notReported'],true)?86400:600;
            $temp=@tempnam($dir,'policy-');
            if ($temp!==false) { @chmod($temp,0600); if (@file_put_contents($temp,json_encode(['retryUntil'=>time()+$ttl,'result'=>$result]))!==false) @rename($temp,$file); else @unlink($temp); }
        }
        if ($lock) { flock($lock,LOCK_UN); fclose($lock); }
        return $result;
    }
    private static function fetch( $url) {
        if (!function_exists('curl_init') || !defined('CURL_SSLVERSION_TLSv1_2')) return [0,''];
        $ch=curl_init($url); $bytes='';
        try {
            curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>3,CURLOPT_PROXY=>'',CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$bytes){if(strlen($bytes)+strlen($chunk)>262144)return 0;$bytes.=$chunk;return strlen($chunk);}]);
            $ok=curl_exec($ch); return $ok===false?[0,'']:[(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),$bytes];
        } finally { curl_close($ch); }
    }
    public static function display( $policy) {
        $out=[];
        foreach ($policy as $value) {
            $key=in_array($value,['NR','OP','CC','LC'],true)?$value:($value==='Short and stable suffix lengths will be prioritized to facilitate their use in printed academic citations'?'short':null);
            $out[]=['original'=>$value,'description'=>$key?__('plugins.pubIds.simplearkpubid.info.policy.'.$key):$value];
        }
        return $out;
    }
}
