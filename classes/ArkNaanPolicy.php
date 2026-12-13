<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
use APP\core\Application;
use PKP\config\Config;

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
    public static function lookup(string $ark): array {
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
        if (is_array($saved) && isset($saved['retryUntil']) && $saved['retryUntil']>time() && is_array($saved['result']??null)) return $saved['result'];
        $lock=$file!=='' ? @fopen($file.'.lock','c') : false;
        if ($lock && !flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return is_array($saved['result']??null)?$saved['result']:$result; }
        try {
            // Fixed official endpoint only, TLS verified, no redirects to arbitrary hosts.
            $client=Application::get()->getHttpClient();
            $options=['headers'=>['Accept'=>'application/json'],'connect_timeout'=>2,'timeout'=>3,'read_timeout'=>2,'verify'=>true,'allow_redirects'=>false,'http_errors'=>false,'stream'=>true];
            $response=$client->request('GET',$source,$options);
            if (in_array($response->getStatusCode(),[301,302,303,307,308,404],true)) {
                $response->getBody()->close();
                $response=$client->request('GET','https://arks.org/ark:/'.$naan,$options);
                if ($response->getStatusCode()===200) $result['source']='https://arks.org/ark:/'.$naan;
            }
            if ($response->getStatusCode()===200) {
                $body=$response->getBody(); $bytes=''; $deadline=microtime(true)+3;
                while (!$body->eof() && strlen($bytes)<=262144 && microtime(true)<$deadline) { $chunk=$body->read(8192); if ($chunk==='') break; $bytes.=$chunk; }
                $body->close();
                if (strlen($bytes)<=262144 && is_array($json=json_decode($bytes,true))) {
                    $result['policy']=self::parse($json);
                    $result['status']=$result['policy']?'available':'notReported';
                    $result['retrievedAt']=gmdate('c');
                }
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
    public static function display(array $policy): array {
        $out=[];
        foreach ($policy as $value) {
            $key=match($value){'NR'=>'NR','OP'=>'OP','CC'=>'CC','LC'=>'LC',
                'Short and stable suffix lengths will be prioritized to facilitate their use in printed academic citations'=>'short',default=>null};
            $out[]=['original'=>$value,'description'=>$key?__('plugins.pubIds.simplearkpubid.info.policy.'.$key):$value];
        }
        return $out;
    }
}
