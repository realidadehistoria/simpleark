<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
final class ArkInstallationGuard
{
    private static ?PDO $pdo = null;
    private static ?string $name = null;
    private static ?string $driver = null;
    private static ?array $pgKey = null;

    /**
     * One database-scoped mutex for ARK writers, not one per journal. Keep the
     * connection lock until request shutdown: PKP validates and writes in
     * separate calls, so unlocking after validation would reopen the race.
     * Acquire before plugin-managed transactions. No table, DDL or filesystem
     * permissions are required. Failure is closed, never an unlocked write.
     */
    public static function acquire(): void
    {
        $pdo = DB::connection()->getPdo();
        if (self::$pdo !== null) {
            if (self::$pdo !== $pdo) throw new RuntimeException('ARK database connection changed during assignment.', 503);
            if (self::$driver === 'mysql') {
                $stmt = $pdo->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                $stmt->execute([self::$name]);
                if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('ARK assignment lock was lost.', 503);
            }
            return;
        }
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
            if ($database === '') throw new RuntimeException('ARK database name unavailable.', 503);
            $name = 'simpleark:' . substr(hash('sha256', $database), 0, 54);
            $stmt = $pdo->prepare('SELECT GET_LOCK(?, 2)');
            $stmt->execute([$name]);
            if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('ARK assignment lock unavailable; retry.', 503);
            self::$name = $name;
        } elseif ($driver === 'pgsql') {
            // PostgreSQL advisory locks are already scoped to a database.
            $key = [1935766123, 167984713];
            $stmt = $pdo->prepare('SELECT CASE WHEN pg_try_advisory_lock(CAST(? AS integer), CAST(? AS integer)) THEN 1 ELSE 0 END');
            $deadline = microtime(true) + 2;
            do {
                $stmt->execute($key);
                $locked = (int)$stmt->fetchColumn() === 1;
                $stmt->closeCursor();
                if ($locked) break;
                usleep(100000);
            } while (microtime(true) < $deadline);
            if (!$locked) throw new RuntimeException('ARK assignment lock unavailable; retry.', 503);
            self::$pgKey = $key;
        } else {
            throw new RuntimeException('ARK assignment requires a supported database lock.', 503);
        }
        self::$pdo = $pdo;
        self::$driver = $driver;
        register_shutdown_function([self::class, 'release']);
    }

    public static function held(): bool { return self::$pdo !== null; }

    public static function release(): void
    {
        $pdo = self::$pdo;
        if (!$pdo) return;
        try {
            // A failed request must not leave a transaction uncommitted when
            // releasing a session mutex (e.g. a persistent PDO connection).
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (self::$driver === 'mysql') {
                $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $stmt->execute([self::$name]);
            } elseif (self::$driver === 'pgsql') {
                $stmt = $pdo->prepare('SELECT pg_advisory_unlock(CAST(? AS integer), CAST(? AS integer))');
                $stmt->execute(self::$pgKey);
            }
        } catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] Assignment lock release failed: ' . $e->getMessage());
        } finally {
            self::$pdo = null; self::$name = null; self::$driver = null; self::$pgKey = null;
        }
    }

    /** Read from the writer; a locking read also avoids an older transaction snapshot. */
    public static function fresh($query)
    {
        $query->useWritePdo();
        if (DB::connection()->transactionLevel() > 0) $query->lockForUpdate();
        return $query;
    }
}
