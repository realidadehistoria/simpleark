<?php

namespace APP\plugins\pubIds\simplearkpubid\classes;

/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: AGPL-3.0-only */
/** Pure, request-local rules for implicit ARK qualifiers. No I/O except the local ISO registry. */
final class ArkQualifierResolver
{
    private static ?array $languages = null;

    /** Public aliases are independent of the active UI language. */
    public const LANGUAGE_ALIASES = [
        'spanish'=>'es','espanol'=>'es','español'=>'es','castellano'=>'es','espanhol'=>'es','espagnol'=>'es',
        'english'=>'en','ingles'=>'en','inglés'=>'en','inglês'=>'en','anglais'=>'en',
        'portuguese'=>'pt','portugues'=>'pt','portugués'=>'pt','português'=>'pt','portugais'=>'pt',
        'ptbr'=>'pt-br','brasil'=>'pt-br','brazil'=>'pt-br','brazilian-portuguese'=>'pt-br','portugues-brasil'=>'pt-br',
        'ptpt'=>'pt-pt','portugal'=>'pt-pt','french'=>'fr','frances'=>'fr','francés'=>'fr','francês'=>'fr','français'=>'fr','francais'=>'fr',
        'arabic'=>'ar','arabe'=>'ar','árabe'=>'ar','عربي'=>'ar','العربية'=>'ar',
    ];
    public const VERSION_ALIASES = [
        'current'=>'current','actual'=>'current','atual'=>'current','actuel'=>'current','courant'=>'current','الحالي'=>'current',
        'latest'=>'latest','last'=>'latest','ultimo'=>'latest','último'=>'latest','derniere'=>'latest','dernier'=>'latest','الأخير'=>'latest',
        'first'=>'first','primero'=>'first','primera'=>'first','primeiro'=>'first','primeira'=>'first','premier'=>'first','premiere'=>'first','الأول'=>'first',
        'previous'=>'previous','prev'=>'previous','anterior'=>'previous','precedent'=>'previous','précédent'=>'previous','السابق'=>'previous',
        'next'=>'next','siguiente'=>'next','seguinte'=>'next','proximo'=>'next','próximo'=>'next','suivant'=>'next','التالي'=>'next',
    ];
    public const FORMAT_ALIASES = ['htm'=>'html','jpeg'=>'jpg','tiff'=>'tif','text'=>'txt','texto'=>'txt','jats'=>'xml'];
    public const QUERY_ALIASES = [
        'erc'=>'erc','erc-support'=>'erc-support', // Named transport alternatives for classic inflections.
        'info'=>'info','information'=>'info','informacion'=>'info','información'=>'info','informacao'=>'info','informação'=>'info',
        'cite'=>'cite','citation'=>'cite','cita'=>'cite','citacion'=>'cite','citacao'=>'cite','citação'=>'cite',
        'all'=>'all','todos'=>'all','todas'=>'all','tout'=>'all','tous'=>'all','الكل'=>'all',
        'versions'=>'versions','versiones'=>'versions','versoes'=>'versions','versões'=>'versions','الإصدارات'=>'versions',
        'formats'=>'formats','formatos'=>'formats','الصيغ'=>'formats',
        'languages'=>'languages','idiomas'=>'languages','langues'=>'languages','linguas'=>'languages','línguas'=>'languages','اللغات'=>'languages',
        'partof'=>'partof','part-of'=>'partof','ispartof'=>'partof','pertenece_a'=>'partof','pertence_a'=>'partof','belongs_to'=>'partof','fait_partie_de'=>'partof','pertenece'=>'partof','parte_de'=>'partof','pertence'=>'partof','belongs'=>'partof','partie_de'=>'partof','جزء_من'=>'partof',
    ];
    public static function requestQuery(): array {
        $raw=[];
        parse_str((string)($_SERVER['QUERY_STRING']??''),$raw);
        $original=explode('?',(string)($_SERVER['REQUEST_URI']??''),2);
        $uri=[];parse_str($original[1]??'',$uri);
        // An empty query and no query are distinct ARK requests. Only the
        // original request target can prove that a single '?' was present.
        $query=$_GET+$raw+$uri;
        if (array_key_exists(1,$original) && $original[1]==='') return ['erc'=>'1']+$query;
        if ((array_key_exists(1,$original) && $original[1]==='?') || (!array_key_exists(1,$original) && (string)($_SERVER['QUERY_STRING']??'')==='?')) return ['erc-support'=>'1']+$query;
        return $query;
    }
    public static function operation(array $query): ?string {
        foreach ($query as $name=>$value) {
            if (is_string($name) && !is_array($value) && isset(self::QUERY_ALIASES[strtolower($name)])) return self::QUERY_ALIASES[strtolower($name)];
        }
        return null;
    }
    /** Exact locale, then bare language, then another regional variant. Never another language. */
    public static function languageRank(string $wanted, string $actual): ?int {
        $wanted=self::language($wanted);
        $actual=self::language($actual);
        if ($actual===null || $wanted===null) return null;
        if ($actual===$wanted) return 0;
        $base=explode('-',$wanted,2)[0];
        if (explode('-',$actual,2)[0]!==$base) return null;
        return $actual===$base ? 1 : 2;
    }
    /** Only public, context-scoped rows supplied by the caller. Numeric absence keeps the legacy latest fallback. */
    public static function chooseVersion(iterable $rows, $wanted, int $boundVersion, int $currentId): ?object {
        $rows=is_array($rows)?$rows:iterator_to_array($rows,false);
        usort($rows,fn($a,$b)=>[(int)$a->version,(int)$a->publication_id]<=>[(int)$b->version,(int)$b->publication_id]);
        if (!$rows) return null;
        if (is_int($wanted)) { foreach(array_reverse($rows) as $r) if ((int)$r->version===$wanted) return $r; return end($rows); }
        if ($wanted==='current') { foreach($rows as $r) if ((int)$r->publication_id===$currentId) return $r; return end($rows); }
        if ($wanted==='latest') return end($rows);
        if ($wanted==='first') return reset($rows);
        if ($wanted==='previous') { foreach(array_reverse($rows) as $r) if ((int)$r->version<$boundVersion) return $r; return null; }
        if ($wanted==='next') { foreach($rows as $r) if ((int)$r->version>$boundVersion) return $r; return null; }
        return null;
    }
    public static function versionInventory(iterable $rows, string $anchor): array {
        $out=[];
        foreach($rows as $r) {
            $v=(int)$r->version;
            $ark=trim((string)($r->ark??''));
            $out[$v]=['version'=>$v,'ark'=>$ark!==''?$ark:null,'selector'=>$anchor.'.'.$v];
        }
        ksort($out,SORT_NUMERIC); return array_values($out);
    }
    /** List evidence-backed representations. Unknown MIME does not imply a format. */
    public static function representationInventory(iterable $rows): array {
        $out=[];
        foreach($rows as $row) {
            $mime=self::effectiveMime($row);
            $formats=[];
            foreach(self::FORMATS as $name=>$patterns) {
                if (isset(self::FORMAT_ALIASES[$name]) || in_array($name,['audio','video','image'],true)) continue;
                if(self::formatMatches($name,$mime)) $formats[]=$name;
            }
            $lang=self::language((string)($row->locale??''));
            $path=(string)($row->url_path??'');
            $entry=['formats'=>$formats,'language'=>$lang,'mime'=>$mime,'path'=>$path!==''?$path:null];
            $out[json_encode($entry)]=$entry;
        }
        return array_values($out);
    }

    /** Hyphens are insignificant in assigned ARK identities, not in the
     * unparsed qualifier suffix. Never pass a whole request to this method. */
    public static function bindingKey(string $ark): string
    {
        return strtolower(str_replace('-', '', preg_replace('~^ark:/?~i', 'ark:', trim($ark))));
    }

    /** SQL lookup forms for registered ancestors only (not qualifier parsing). */
    public static function lookupKeys(array $candidates): array
    {
        $keys = [];
        foreach (array_keys($candidates) as $candidate) {
            $key = self::bindingKey($candidate);
            $keys[$key] = true;
            $keys['ark:/' . substr($key, 4)] = true;
        }
        return array_keys($keys);
    }

    /** Longest registered prefix first, preserving both accepted ARK spellings. */
    public static function candidates(string $ark): array
    {
        if (!preg_match('~^ark:/?[A-Za-z0-9]{1,32}/(.+)$~D', $ark, $m, PREG_OFFSET_CAPTURE)) return [];
        $nameStart = $m[1][1];
        $prefixes = [$ark];
        for ($i = strlen($ark) - 1; $i > $nameStart; --$i) {
            if ($ark[$i] === '.' || $ark[$i] === '/') $prefixes[] = substr($ark, 0, $i);
        }
        $result = [];
        foreach ($prefixes as $prefix) {
            if ($prefix !== $ark && $prefix[strlen($prefix)-1] === '/') continue;
            $suffix = substr($ark, strlen($prefix));
            $alternate = str_starts_with($prefix, 'ark:/') ? 'ark:' . substr($prefix, 5) : 'ark:/' . substr($prefix, 4);
            $result[$prefix] = $suffix;
            $result[$alternate] = $suffix;
        }
        return $result;
    }

    /** ISO 639-1/2/3 aliases and optional BCP 47 region/script subtags. */
    public static function language(string $value, bool $aliases = true): ?string
    {
        $value = strtolower(str_replace('_', '-', $value));
        if($aliases) $value = self::LANGUAGE_ALIASES[$value] ?? $value;
        if (!preg_match('/^([a-z]{2,3})((?:-[a-z0-9]{2,8})*)$/D', $value, $m)) return null;
        self::$languages ??= json_decode(file_get_contents(__DIR__ . '/ark-languages.json'), true, 512, JSON_THROW_ON_ERROR);
        return isset(self::$languages[$m[1]]) ? self::$languages[$m[1]] . $m[2] : null;
    }

    public static function languageMatches(string $wanted, string $actual): bool
    {
        return self::languageRank($wanted,$actual)!==null;
    }

    /** Explicit format names take precedence over ISO codes and custom paths. */
    private const FORMATS = [
        'pdf'=>['application/pdf'], 'xml'=>['application/xml','text/xml','application/*+xml'],
        'html'=>['text/html','application/xhtml+xml'], 'htm'=>['text/html','application/xhtml+xml'],
        'xhtml'=>['application/xhtml+xml'], 'epub'=>['application/epub+zip'],
        'txt'=>['text/plain'], 'csv'=>['text/csv','application/csv'], 'tsv'=>['text/tab-separated-values'],
        'json'=>['application/json','application/*+json'], 'zip'=>['application/zip','application/x-zip-compressed'],
        'doc'=>['application/msword'], 'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'odt'=>['application/vnd.oasis.opendocument.text'], 'rtf'=>['application/rtf','text/rtf'],
        'xls'=>['application/vnd.ms-excel'], 'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ods'=>['application/vnd.oasis.opendocument.spreadsheet'], 'ppt'=>['application/vnd.ms-powerpoint'],
        'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'], 'gif'=>['image/gif'],
        'svg'=>['image/svg+xml'], 'webp'=>['image/webp'], 'tif'=>['image/tiff'], 'tiff'=>['image/tiff'],
        'mp3'=>['audio/mpeg','audio/mp3'], 'wav'=>['audio/wav','audio/x-wav','audio/wave'],
        'ogg'=>['audio/ogg','video/ogg','application/ogg'], 'mp4'=>['video/mp4','audio/mp4'],
        'webm'=>['video/webm','audio/webm'], 'audio'=>['audio/*'], 'video'=>['video/*'], 'image'=>['image/*'],
    ];

    public static function formatMatches(string $format, string $mime): bool
    {
        $mime = strtolower(trim(explode(';', $mime, 2)[0]));
        foreach (self::FORMATS[$format] ?? [] as $pattern) {
            if ($mime === $pattern) return true;
            if (str_contains($pattern, '*') && preg_match('~^' . str_replace('\\*', '[^/]+', preg_quote($pattern, '~')) . '$~D', $mime)) return true;
        }
        return false;
    }

    /** Infer a remote representation's format without contacting its host.
     * Only explicit known extensions or exact format labels are evidence. Broad
     * media labels identify a family, not a specific encoding (e.g. audio != mp3).
     */
    public static function remoteMime(string $url, string $label): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host'])) return '';
        $extension = strtolower(pathinfo(rawurldecode($parts['path'] ?? ''), PATHINFO_EXTENSION));
        if (isset(self::FORMATS[$extension]) && !in_array($extension, ['audio', 'video', 'image'], true)) {
            return self::FORMATS[$extension][0];
        }
        $label = strtolower(trim($label));
        if (isset(self::FORMATS[$label])) {
            return match ($label) {
                'audio', 'video', 'image' => $label . '/unknown',
                default => self::FORMATS[$label][0],
            };
        }
        return '';
    }

    /** Local MIME is authoritative; infer only for a remote galley without it. */
    private static function effectiveMime(object $row): string
    {
        $mime = (string)($row->mime ?? '');
        if (trim($mime) !== '') return $mime;
        return self::remoteMime((string)($row->remote_url ?? ''), (string)($row->label ?? ''));
    }

    /** A slash denotes a component, not a galley selector. Unbound components fall back to their parent.
     * Only interpret the dot qualifiers of the closest bound object itself.
     */
    public static function parse(string $suffix, bool $allowVersions = true): array
    {
        $result = ['language'=>null, 'selectors'=>[], 'version'=>null];
        if (!str_starts_with($suffix, '.')) return $result;
        $variant = explode('/', substr($suffix, 1), 2)[0];
        $pathRun = [];
        foreach (explode('.', $variant) as $token) {
            if ($token === '') continue;
            $lower = strtolower($token);
            $lower = self::FORMAT_ALIASES[$lower] ?? $lower;
            if ($allowVersions && preg_match('/^([1-9][0-9]{0,8})a?$/D', $lower, $version)) {
                $pathRun = [];
                $result['version'] = (int)$version[1];
            } elseif ($allowVersions && isset(self::VERSION_ALIASES[$lower])) {
                $pathRun = [];
                $result['version'] = self::VERSION_ALIASES[$lower];
            } elseif (isset(self::FORMATS[$lower])) {
                $pathRun = [];
                $result['selectors'][] = ['kind'=>'format', 'value'=>$lower];
            } elseif (($language = self::language($token)) !== null) {
                $pathRun = [];
                $result['language'] = $language;
            } else {
                $pathRun[] = $token;
                $result['selectors'][] = ['kind'=>'path', 'value'=>$token];
                if (count($pathRun) > 1) $result['selectors'][] = ['kind'=>'path', 'value'=>implode('.', $pathRun)];
            }
        }
        return $result;
    }

    /** Match the requested UI language against actual enabled journal locales. */
    public static function uiLocale(?string $language, array $supported, string $primary): ?string
    {
        if ($language === null) return null;
        if (!(array_values($supported) === $supported)) $supported=array_keys($supported);
        $ranked=[];
        foreach ($supported as $locale) {
            $rank=self::languageRank($language,(string)$locale);
            if ($rank!==null) $ranked[]=[ $rank, $locale===$primary?0:1, (string)$locale ];
        }
        sort($ranked); return $ranked[0][2]??($primary!==''?$primary:null);
    }

    /** Select a real representation. A failed explicit format must never silently switch format or language.
     * Unknown custom variants may fall back to the preceding variant; never to a different explicit format.
     */
    public static function selectGalley(array $parsed, iterable $rows, string $primary): ?int
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $language = $parsed['language'];
        // A bare language requests the localized landing page, not an arbitrary galley.
        $lastFormat = null;
        foreach ($parsed['selectors'] as $selector) {
            if ($selector['kind'] === 'format') $lastFormat = $selector['value'];
        }
        foreach (array_reverse($parsed['selectors']) as $selector) {
            $matches = [];
            foreach ($rows as $row) {
                if ($language !== null && !self::languageMatches($language, (string)$row->locale)) continue;
                if ($selector['kind'] === 'format') {
                    if (!self::formatMatches($selector['value'], self::effectiveMime($row))) continue;
                } elseif ((string)$row->url_path !== $selector['value']
                    || ($lastFormat !== null && !self::formatMatches($lastFormat, self::effectiveMime($row)))) continue;
                $matches[] = $row;
            }
            if ($matches) {
                usort($matches, static function ($a, $b) use ($primary, $language) {
                    $ar=$language===null?0:self::languageRank($language,(string)$a->locale);
                    $br=$language===null?0:self::languageRank($language,(string)$b->locale);
                    $ap = (string)$a->locale === $primary ? 0 : 1;
                    $bp = (string)$b->locale === $primary ? 0 : 1;
                    return [$ar, $ap, (float)$a->seq, (int)$a->galley_id] <=> [$br, $bp, (float)$b->seq, (int)$b->galley_id];
                });
                return (int)$matches[0]->galley_id;
            }
            if ($selector['kind'] === 'format') return null;
        }
        return null;
    }
}
