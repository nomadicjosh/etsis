<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

final class AddSisProfileRequestReviewIndex extends Migration
{
    public static function define(AlterTable $table): void
    {
        $table->index(['status', 'id'], 'spur_review_queue');
    }

    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Profile request review indexes require a database connection.');
        }
        $pdo = $adapter->connection()->pdo;
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $query = match ($driver) {
            'mysql' => 'SELECT 1 FROM information_schema.statistics '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            'pgsql' => 'SELECT 1 FROM pg_indexes '
            . 'WHERE schemaname = current_schema() AND tablename = ? AND indexname = ?',
            'sqlite' => "SELECT 1 FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND name = ?",
            'sqlsrv', 'dblib' => 'SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(?) AND name = ?',
            'oci' => 'SELECT 1 FROM user_indexes WHERE table_name = ? AND index_name = ?',
            default => throw new LogicException('Unsupported profile request index dialect.'),
        };
        $name = $driver === 'pgsql' ? 'sis_profile_update_requests_spur_review_queue' : 'spur_review_queue';
        $statement = $pdo->prepare($query);
        $statement->execute(['sis_profile_update_requests', $name]);
        $found = $statement->fetchColumn() !== false;
        $statement->closeCursor();
        if (!$found) {
            $this->schema()->alter('sis_profile_update_requests', self::define(...));
        }
    }

    public function down(): void
    {
        throw new LogicException('Retain the profile request review index for the bounded staff worklist.');
    }
}
