<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;

/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
final class ArkArticleVersions
{
    /** Equivalent classic and modern forms, preserving the database's case-folded lookup. */
    public static function key(string $ark): string
    {
        return ArkQualifierResolver::bindingKey($ark);
    }

    /** Prefer public current bindings for legacy copied ARKs; otherwise latest eligible. */
    public static function compareBindings(object $a, object $b): int
    {
        $rank = static fn($r) => [
            (int)$r->object_status === 3 && (int)$r->publication_status === 3 ? 1 : 0,
            (int)$r->publication_id === (int)$r->current_publication_id ? 1 : 0,
            (int)$r->version, (int)$r->publication_id,
        ];
        return $rank($b) <=> $rank($a);
    }

    /** Rows are public publications of one identified article in its own journal.
     * Match the editorial version number, not the global publication ID.
     * If unavailable, use the latest eligible version (ties: highest ID).
     */
    public static function select(iterable $rows, int $wanted): ?object
    {
        $requested = null;
        $latest = null;
        foreach ($rows as $row) {
            $version = (int)$row->version;
            if ($version < 1) continue;
            if ($version === $wanted && ($requested === null || (int)$row->publication_id > (int)$requested->publication_id)) {
                $requested = $row;
            }
            if ($latest === null || [$version, (int)$row->publication_id] > [(int)$latest->version, (int)$latest->publication_id]) {
                $latest = $row;
            }
        }
        return $requested ?? $latest;
    }
}
