<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
/** Recover only explicit ARK requests; leave native Resolver doi/vnp/ynp alone. */
final class ArkLegacyRoute {
    public static function extract(array $args, string $uri = '', $queryArk = null): ?string {
        foreach ($args as $arg) if (!is_scalar($arg)) return null;
        $path = implode('/', array_map('strval',$args));
        $ark = self::parse($path, $queryArk);
        if ($ark !== null) return $ark;
        // Raw path fallback for rewritten URLs, never search the query string.
        $raw = parse_url($uri, PHP_URL_PATH);
        if (is_string($raw) && preg_match('~(?:^|/)gateway/plugin/(.+)$~iD', $raw,$m)) {
            return self::parse($m[1], $queryArk);
        }
        return null;
    }
    private static function parse(string $path, $queryArk): ?string {
        $path = trim(rawurldecode($path), '/');
        if (!preg_match('~^(pubIdResolver|resolverPlugin|resolver)(?:/?(ark:.*)|/(ark/.*))?$~iD',$path,$m)) return null;
        $ark = $m[2] ?? '';
        if ($ark === '' && !empty($m[3])) $ark = 'ark:'.substr($m[3],4);
        if ($ark === '' && is_string($queryArk)) $ark = trim($queryArk);
        if (!preg_match('~^ark:/?[A-Za-z0-9]{1,32}/[^\x00-\x20\x7f?#]+$~iD',$ark) || strlen($ark)>2048) return null;
        return preg_replace('/^ark:/i','ark:',$ark);
    }
}
