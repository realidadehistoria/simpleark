<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. GPL-2.0-only. Private PHP 5.6 compatibility helpers. */
final class ArkPhp56 {
    public static function contains($haystack,$needle){return $needle===''||strpos($haystack,$needle)!==false;}
    public static function startsWith($haystack,$needle){return $needle===''||strncmp($haystack,$needle,strlen($needle))===0;}
    public static function endsWith($haystack,$needle){return $needle===''||(strlen($needle)<=strlen($haystack)&&substr($haystack,-strlen($needle))===$needle);}
    public static function valueOr($value,$default){return $value===null?$default:$value;}
    public static function at($array,$key,$default){return isset($array[$key])?$array[$key]:$default;}
    public static function rowCount($rows){return isset($rows[0]->n)?$rows[0]->n:0;}
    public static function compare($a,$b){return $a==$b?0:($a<$b?-1:1);}
    public static function encode($value,$flags=0,$depth=512){$json=json_encode($value,$flags,$depth);if($json===false)throw new RuntimeException('JSON encoding failed.');return $json;}
    public static function decode($json,$assoc=false,$depth=512){$value=json_decode($json,$assoc,$depth);if(json_last_error()!==JSON_ERROR_NONE)throw new RuntimeException('JSON decoding failed.');return $value;}
    public static function intdiv($n,$d){if($n<0||$d<=0)throw new InvalidArgumentException('Invalid nonnegative division.');return (int)(($n-($n%$d))/$d);}
    public static function random_bytes($n){
        if(function_exists('random_bytes'))return random_bytes($n);
        if(!function_exists('openssl_random_pseudo_bytes'))throw new RuntimeException('Cryptographic randomness unavailable.',503);
        $strong=false;$bytes=openssl_random_pseudo_bytes($n,$strong);
        if(!$strong||!is_string($bytes)||strlen($bytes)!==$n)throw new RuntimeException('Cryptographic randomness unavailable.',503);return $bytes;
    }
    public static function random_int($min,$max){
        if(function_exists('random_int'))return random_int($min,$max);
        $range=$max-$min+1;if($range<1||$range>16777216)throw new InvalidArgumentException('Unsupported random range.');
        $limit=16777216-(16777216%$range);do{$b=self::random_bytes(3);$r=ord($b[0])*65536+ord($b[1])*256+ord($b[2]);}while($r>=$limit);return $min+($r%$range);
    }
}
