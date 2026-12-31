<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use InvalidArgumentException;

/**
 * Identifiers are already quoted by SqlRecords. Lock reads must not establish an old snapshot.
 * A shared lock lets readers of the same row proceed together while a writer's exclusive lock waits for them;
 * Oracle has no shared row lock, so it keeps the exclusive form. SQLite serializes writers at the database.
 */
final class SqlRowLock
{
    public static function select(
        string $table,
        string $key,
        string $driver,
        bool $allColumns = false,
        bool $shared = false,
    ): string {
        $columns = $allColumns ? '*' : $key;
        if ($shared) {
            return match ($driver) {
                'pgsql' => "SELECT $columns FROM $table WHERE $key = ? FOR SHARE",
                // MariaDB has no FOR SHARE clause; MySQL 8 accepts both spellings.
                'mysql' => "SELECT $columns FROM $table WHERE $key = ? LOCK IN SHARE MODE",
                'oci' => "SELECT $columns FROM $table WHERE $key = ? FOR UPDATE",
                'sqlsrv' => "SELECT $columns FROM $table WITH (HOLDLOCK, ROWLOCK) WHERE $key = ?",
                'sqlite' => "SELECT $columns FROM $table WHERE $key = ?",
                default => throw new InvalidArgumentException('Unsupported database lock dialect.'),
            };
        }
        return match ($driver) {
            'mysql', 'pgsql', 'oci' => "SELECT $columns FROM $table WHERE $key = ? FOR UPDATE",
            'sqlsrv' => "SELECT $columns FROM $table WITH (UPDLOCK, ROWLOCK) WHERE $key = ?",
            'sqlite' => "SELECT $columns FROM $table WHERE $key = ?",
            default => throw new InvalidArgumentException('Unsupported database lock dialect.'),
        };
    }
}
