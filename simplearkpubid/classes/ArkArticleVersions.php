<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
final class ArkArticleVersions
{
    /** Equivalent classic and modern forms, preserving the database's case-folded lookup. */
    public static function key(string $ark): string
    {
        return ArkQualifierResolver::bindingKey($ark);
    }

}
