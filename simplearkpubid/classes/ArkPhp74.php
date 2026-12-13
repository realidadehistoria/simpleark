<?php
/** Internal PHP 7.4-compatible string operations. */
final class ArkPhp74 {
    public static function contains(string $haystack,string $needle): bool { return $needle === '' || strpos($haystack,$needle)!==false; }
    public static function startsWith(string $haystack,string $needle): bool { return $needle === '' || strncmp($haystack,$needle,strlen($needle))===0; }
    public static function endsWith(string $haystack,string $needle): bool { return $needle === '' || (strlen($needle)<=strlen($haystack) && substr($haystack,-strlen($needle))===$needle); }
}
