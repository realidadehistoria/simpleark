<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
final class ArkPreprintVersions {
    /** Only public rows from the identified submission are supplied. Exact ARKs remain version-specific. */
    public static function select(array $rows, int $boundId, ?int $wanted): ?object {
        $bound=null; $requested=null; $latest=null;
        foreach ($rows as $row) {
            if ((int)$row->publication_id === $boundId) $bound=$row;
            if ($wanted !== null && (int)$row->version === $wanted) $requested=$row;
            if ($latest===null || [(int)$row->version,(int)$row->publication_id] > [(int)$latest->version,(int)$latest->publication_id]) $latest=$row;
        }
        if (!$bound) return null;
        return $wanted===null ? $bound : ($requested??$latest);
    }
    public static function path($bestId, int $publicationId, int $currentId, int $publicCount, ?string $galley=null): array {
        $path=[$bestId];
        if ($publicCount!==1 || $publicationId!==$currentId || $galley==='version') { $path[]='version'; $path[]=$publicationId; }
        if ($galley!==null) $path[]=$galley;
        return $path;
    }
}
