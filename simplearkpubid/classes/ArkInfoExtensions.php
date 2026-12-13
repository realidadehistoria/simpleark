<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
/** Public ?info extension contract v1. No dependency on any particular provider. */
final class ArkInfoExtensions {
    const HOOK = 'SimpleARK::info';
    const CONTRACT_VERSION = 1;

    /** Call only after the native public-resource and metadata checks succeed. */
    public static function collect( $platform, $contextId, $locale, $format, $resource, $info) {
        $empty = ['data'=>[], 'sections'=>[]];
        if (!in_array($format, ['html', 'json'], true)) return $empty;
        $meta = $info['meta'];
        $type = $resource['page']==='monograph' ? 'book' : $resource['page'];
        $context = [
            'contractVersion'=>self::CONTRACT_VERSION,
            'platform'=>$platform, 'contextId'=>$contextId, 'locale'=>$locale,
            'format'=>$format, 'type'=>$type,
            'ark'=>$meta['id'], 'requestedArk'=>$info['requestedArk'],
            'submissionId'=>$type==='issue' ? null : (int)$resource['id'],
            'issueId'=>$type==='issue' ? (int)$resource['id'] : null,
            'publicationId'=>!empty($resource['publicationId']) ? (int)$resource['publicationId'] : null,
            'chapterId'=>!empty($resource['chapterId']) ? (int)$resource['chapterId'] : null,
            'sourceChapterId'=>!empty($resource['sourceChapterId']) ? (int)$resource['sourceChapterId'] : null,
            'version'=>isset($resource['version']) ? (int)$resource['version'] : null,
            'requestedVersion'=>is_int((isset($resource['requestedVersion']) ? $resource['requestedVersion'] : null)) ? $resource['requestedVersion'] : null,
            'requestedVersionSelector'=>is_string((isset($resource['requestedVersion']) ? $resource['requestedVersion'] : null)) ? $resource['requestedVersion'] : null,
            'metadata'=>$meta,
        ];
        $extensions = [];
        try {
            // Native PKP hook signature: ($hookName, $context, &$extensions).
            HookRegistry::call(self::HOOK, [$context, &$extensions]);
        } catch (\Exception $e) {
            // Optional extension failure must not replace the native response.
            error_log('[Simple ARK info extensions] '.get_class($e));
            return $empty;
        }
        return self::normalize($extensions);
    }

    /** Accept only bounded JSON-compatible data and escaped-text presentation blocks. */
    public static function normalize($extensions) {
        $out = ['data'=>[], 'sections'=>[]];
        if (!is_array($extensions)) return $out;
        foreach (array_slice($extensions, 0, 16, true) as $provider=>$value) {
            if (!is_string($provider) || !preg_match('/^[a-z][a-z0-9._-]{0,63}$/D', $provider) || !is_array($value)) continue;
            if (isset($value['data']) && is_array($value['data'])) {
                try {
                    $encoded = ArkPhp56::encode($value['data'], 0, 32);
                    if (strlen($encoded) <= 131072) {
                        // Decode without associative conversion to preserve object/list JSON shape.
                        $out['data'][$provider] = ArkPhp56::decode($encoded, false, 32);
                    }
                } catch (\Exception $e) { /* Ignore invalid data, preserve other providers. */ }
            }
            if (!is_array((isset($value['sections']) ? $value['sections'] : null))) continue;
            foreach (array_slice($value['sections'], 0, 16) as $section) {
                if (!is_array($section) || ($title=self::text((isset($section['title']) ? $section['title'] : null), 512))==='') continue;
                $block = ['title'=>$title, 'paragraphs'=>[], 'items'=>[]];
                if (is_array((isset($section['paragraphs']) ? $section['paragraphs'] : null))) foreach (array_slice($section['paragraphs'], 0, 32) as $paragraph) {
                    if (($text=self::text($paragraph, 16384))!=='') $block['paragraphs'][]=$text;
                }
                if (is_array((isset($section['items']) ? $section['items'] : null))) foreach (array_slice($section['items'], 0, 64) as $item) {
                    if (!is_array($item) || ($label=self::text((isset($item['label']) ? $item['label'] : null), 1024))==='') continue;
                    $url=self::text((isset($item['url']) ? $item['url'] : null), 4096);
                    $block['items'][]=['label'=>$label, 'text'=>self::text((isset($item['text']) ? $item['text'] : null), 16384), 'url'=>ArkCitationBridge::safeUrl($url)?$url:''];
                }
                if ($block['paragraphs'] || $block['items']) $out['sections'][]=$block;
            }
        }
        return $out;
    }

    private static function text($value, $maxBytes) {
        if (!is_string($value) || strlen($value)>$maxBytes || !preg_match('//u', $value)) return '';
        return trim($value);
    }
}
