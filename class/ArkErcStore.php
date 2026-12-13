<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: AGPL-3.0-only */
final class ArkErcStore {
    public static function key(string $ark): string {
        return preg_replace('~^ark:/?~', 'ark:', $ark);
    }
    public static function ensure(PDO $db): void {
        $db->exec('CREATE TABLE IF NOT EXISTS ark_erc (ark TEXT PRIMARY KEY, who TEXT NOT NULL, what TEXT NOT NULL, "when" TEXT NOT NULL)');
    }
    public static function exists(PDO $db, string $ark): bool {
        $key=self::key($ark); $alt='ark:/'.substr($key,4);
        $st=$db->prepare('SELECT 1 FROM issued WHERE id IN (?,?) UNION ALL SELECT 1 FROM bindings WHERE id IN (?,?) LIMIT 1');
        $st->execute([$key,$alt,$key,$alt]);
        return (bool)$st->fetchColumn();
    }
    public static function read(PDO $db, string $ark): array {
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='ark_erc'")->fetchColumn()) return [];
        $st=$db->prepare('SELECT who,what,"when" FROM ark_erc WHERE ark=?');
        $st->execute([self::key($ark)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    public static function save(PDO $db, string $ark, array $fields): void {
        $values=[];
        foreach (['who','what','when'] as $field) {
            $value=$fields[$field]??null;
            if (!is_string($value)||strlen($value)>4096||!preg_match('//u',$value)) throw new InvalidArgumentException('Invalid ERC field.');
            $values[]=trim($value);
        }
        $db->exec('BEGIN IMMEDIATE');
        try {
            if (!self::exists($db,$ark)) throw new RuntimeException('Unknown ARK.');
            $st=$db->prepare('INSERT OR REPLACE INTO ark_erc (ark,who,what,"when") VALUES (?,?,?,?)');
            $st->execute(array_merge([self::key($ark)],$values));
            $db->exec('COMMIT');
        } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
    }
}
