<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisLedgerOpenings extends Migration
{
    public static function definition(CreateTable $table): void
    {
        $table->string('id', 26)->primary()->notNull();
        $table->string('book_id', 26)->notNull();
        $table->string('event_id', 26)->unique()->notNull();
        $table->string('journal_id', 26)->index();
        $table->index(['book_id', 'id'], 'sgo_book_page');
    }

    public static function accountIndex(AlterTable $table): void
    {
        $table->index(['currency', 'id'], 'ssa_currency_page');
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_gl_openings', clear: true)) {
            $this->schema()->create('sis_gl_openings', self::definition(...));
        }
        if (!$this->hasAccountIndex()) {
            $this->schema()->alter('sis_student_accounts', self::accountIndex(...));
        }
    }

    private function hasAccountIndex(): bool
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Opening-position indexes require a database connection.');
        }
        $pdo = $adapter->connection()->pdo;
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = match ($driver) {
            'mysql' => 'SELECT 1 FROM information_schema.statistics WHERE TABLE_SCHEMA = DATABASE() '
            . 'AND TABLE_NAME = ? AND INDEX_NAME = ?',
            'pgsql' => 'SELECT 1 FROM pg_indexes WHERE schemaname = current_schema() AND tablename = '
            . '? AND indexname = ?',
            'sqlite' => "SELECT 1 FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND name = ?",
            'sqlsrv', 'dblib' => 'SELECT 1 FROM sys.indexes WHERE object_id = OBJECT_ID(?) AND name = ?',
            'oci' => 'SELECT 1 FROM user_indexes WHERE LOWER(table_name) = LOWER(?) AND LOWER(index_name) = LOWER(?)',
            default => throw new LogicException('Unsupported opening-position index dialect.'),
        };
        $query = $pdo->prepare($sql);
        $query->execute(['sis_student_accounts',
            $driver === 'pgsql' ? 'sis_student_accounts_ssa_currency_page' : 'ssa_currency_page']);
        $found = $query->fetchColumn() !== false;
        $query->closeCursor();
        return $found;
    }

    public function down(): void
    {
        throw new LogicException('Preserve reviewed opening positions and their original journals.');
    }
}
