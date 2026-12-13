<?php
/** Public HTTPS only; resolve then pin, never use environment proxies or redirects. */
final class ArkPublicApiTransport
{
    private static $failed=false;
    private static $started=null;
    private static function remaining() {
        if(self::$failed)throw new \RuntimeException('API communication stopped for this operation.',503);
        self::$started=(isset(self::$started) ? self::$started : microtime(true));
        $remaining=(int)floor(45-(microtime(true)-self::$started));
        if($remaining<1)throw new \RuntimeException('API operation time budget exhausted.',503);
        return $remaining;
    }
    public static function publicIp( $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        // PHP 7.4 lacks GLOBAL_RANGE. Apply conservative exclusions in both runtimes;
        // on newer PHP also apply the native global-range filter.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        if (defined('FILTER_FLAG_GLOBAL_RANGE') && !filter_var($ip, FILTER_VALIDATE_IP, constant('FILTER_FLAG_GLOBAL_RANGE'))) return false;
        $packed = inet_pton($ip);
        if (strlen($packed) === 4) {
            $a = ord($packed[0]); $b = ord($packed[1]); $c = ord($packed[2]);
            if ($a === 0 || $a === 10 || $a === 127 || $a >= 224 || ($a === 100 && $b >= 64 && $b <= 127)
                || ($a === 169 && $b === 254) || ($a === 172 && $b >= 16 && $b <= 31)
                || ($a === 192 && ($b === 168 || ($b === 0 && ($c === 0 || $c === 2)) || ($b === 88 && $c === 99) || ($b === 31 && $c === 196) || ($b === 52 && $c === 193) || ($b === 175 && $c === 48)))
                || ($a === 198 && ($b === 18 || $b === 19 || ($b === 51 && $c === 100)))
                || ($a === 203 && $b === 0 && $c === 113)) return false;
            return true;
        }
        // Restrict to global unicast; exclude transition, documentation and special-purpose ranges.
        if ((ord($packed[0]) & 0xe0) !== 0x20) return false;
        if (substr($packed,0,2) === "\x20\x02" || substr($packed,0,4) === "\x20\x01\x0d\xb8"
            || (substr($packed,0,2) === "\x20\x01" && (ord($packed[2]) & 0xfe) === 0)
            || substr($packed,0,2) === "\x3f\xff") return false;
        return true;
    }
    public static function target( $url) {
        if (strlen($url)>512 || preg_match('/[\x00-\x20\x7f\\\\%]/', $url) || !filter_var($url,FILTER_VALIDATE_URL)) throw new \InvalidArgumentException('Invalid HTTPS API URL.',422);
        $p=parse_url($url);
        if (!is_array($p) || strtolower((isset($p['scheme']) ? $p['scheme'] : ''))!=='https' || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])
            || !preg_match('~^/(?:[A-Za-z0-9._\~-]+/)*api/index\.php$~D', (isset($p['path']) ? $p['path'] : ''))
            || preg_match('~/(?:\.|\.\.)(?:/|$)~', (isset($p['path']) ? $p['path'] : ''))) throw new \InvalidArgumentException('Invalid HTTPS API URL.',422);
        $host=strtolower((isset($p['host']) ? $p['host'] : '')); $port=(isset($p['port']) ? $p['port'] : 443);
        if ($port<1 || $port>65535) throw new \InvalidArgumentException('Invalid API port.',422);
        $ipHost=trim($host,'[]');
        if (filter_var($ipHost,FILTER_VALIDATE_IP)) {
            if (!self::publicIp($ipHost)) throw new \InvalidArgumentException('Non-public API address.',422);
            return [$host,$port,[$ipHost],true];
        }
        // Reject ambiguous numeric and single-label names, including curl's alternate IPv4 forms.
        if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)
            || preg_match('/\.(?:localhost|local|internal|test|invalid|example|onion)$/D',$host)) throw new \InvalidArgumentException('Public DNS name required.',422);
        $records=@dns_get_record($host,DNS_A|DNS_AAAA);
        $ips=[];
        if (is_array($records)) foreach($records as $record) {
            $ip=(isset($record['ip']) ? $record['ip'] : (isset($record['ipv6']) ? $record['ipv6'] : null));
            if ($ip===null) continue;
            if (!self::publicIp($ip)) throw new \InvalidArgumentException('DNS contains non-public API address.',422);
            $ips[]=$ip;
        }
        if (!$ips) throw new \RuntimeException('No public API address resolved.',422);
        return [$host,$port,array_values(array_unique($ips)),false];
    }
    public static function post( $url, $token, $body) {
        $start=microtime(true);
        self::remaining();
        try {
            $result=self::perform($url,$token,$body);
            if($result[1]>=500||$result[1]===429||$result[1]===408){
                self::$failed=true;
                error_log('[Simple ARK API transport] HTTP='.$result[1].' duration_ms='.(int)((microtime(true)-$start)*1000));
            }
            return $result;
        } catch (\Exception $e) {
            self::$failed=true;
            error_log('[Simple ARK API transport] failure='.get_class($e).' code='.(int)$e->getCode().' duration_ms='.(int)((microtime(true)-$start)*1000));
            throw $e;
        }
    }
    private static function perform( $url, $token, $body) {
        if (!function_exists('curl_init') || !defined('CURL_SSLVERSION_TLSv1_2') || !defined('CURLOPT_RESOLVE') || !defined('CURLOPT_NOPROXY') || !defined('CURLINFO_PRIMARY_IP')) throw new \RuntimeException('Secure cURL transport unavailable.',503);
        if (!preg_match('/^[a-fA-F0-9]{64}$/D',$token)) throw new \InvalidArgumentException('Invalid API credential.',401);
        list($host,$port,$ips,$literal)=self::target($url);
        $data=ArkPhp56::encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if(strlen($data)>1500000) throw new \InvalidArgumentException('API request too large.',422);
        $remaining=self::remaining();
        $raw=''; $headers=0; $ch=curl_init($url);
        $options=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$data,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','Authorization: Bearer '.$token],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_CONNECTTIMEOUT=>min(4,$remaining),CURLOPT_TIMEOUT=>min(12,$remaining),
            CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_FRESH_CONNECT=>true,CURLOPT_FORBID_REUSE=>true,
            CURLOPT_WRITEFUNCTION=>static function($ch,$chunk) use (&$raw) {if(strlen($raw)+strlen($chunk)>2097152)return 0;$raw.=$chunk;return strlen($chunk);},
            CURLOPT_HEADERFUNCTION=>static function($ch,$line) use (&$headers) {$headers+=strlen($line);return $headers>65536?0:strlen($line);}];
        if (!$literal) {
            // Pin all verified addresses (libcurl >= 7.59). For earlier versions pin one.
            $addresses=array_map(static function($ip){return strpos($ip,':')!==false?'['.$ip.']':$ip;},$ips);
            if ((ArkPhp56::at(curl_version(),'version_number',0))<0x073b00) $addresses=array_slice($addresses,0,1);
            $options[CURLOPT_RESOLVE]=[$host.':'.$port.':'.implode(',',$addresses)];
        }
        try {
            if (!curl_setopt_array($ch,$options) || curl_exec($ch)===false) throw new \RuntimeException('Simple ARK API transport failed.',503);
            $peer=(string)curl_getinfo($ch,CURLINFO_PRIMARY_IP);
            if(!self::publicIp($peer) || !in_array(inet_pton($peer),array_map('inet_pton',$ips),true)) throw new \RuntimeException('Unexpected API peer address.');
            return [$raw,(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE)];
        } finally {curl_close($ch);}
    }
}
