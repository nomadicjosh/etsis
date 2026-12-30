<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Transfer correction receipts named only external awards, through a foreign key to sis_transfer_awards. Imported
 * transfer awards (sis_imported_transfer_awards) are corrected through the same reviewed path, so the receipt table is
 * rebuilt without that one key. Every existing receipt is copied and counted before the earlier table is dropped.
 * The award a receipt names is still checked against the transfer credit history on every read.
 */
final class AddSisImportedTransferReceipts extends Migration
{
    private const string TABLE = 'sis_transfer_award_changes';
    private const string EARLIER = 'sis_transfer_award_changes_external';
    private const array COLUMNS = ['id', 'award_id', 'credit_id', 'actor_id', 'version', 'kind',
        'encrypted_content', 'created_at'];

    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('Rebuilding transfer correction receipts requires a connection.');
        }
        $schema = $this->schema();
        $connection = $adapter->connection();
        if (!$schema->hasTable(self::TABLE, clear: true)) {
            throw new LogicException('Create the transfer correction receipt table first.');
        }
        if ($schema->hasTable(self::EARLIER, clear: true)) {
            throw new LogicException('An earlier transfer receipt table already exists. Verify both sources.');
        }
        $q = $connection->quoteIdentifier(...);
        $before = (int) $connection->column('SELECT COUNT(*) FROM ' . $q(self::TABLE));
        $schema->renameTable(self::TABLE, self::EARLIER);
        $schema->create(self::TABLE, self::receipts(...));
        $columns = implode(', ', array_map($q, self::COLUMNS));
        $connection->command(
            'INSERT INTO ' . $q(self::TABLE) . ' (' . $columns . ') SELECT ' . $columns . ' FROM ' . $q(self::EARLIER),
        );
        $after = (int) $connection->column('SELECT COUNT(*) FROM ' . $q(self::TABLE));
        $kept = (int) $connection->column(
            'SELECT COUNT(*) FROM ' . $q(self::TABLE) . ' r INNER JOIN ' . $q(self::EARLIER) . ' e ON e.' .
            $q('id') . ' = r.' . $q('id') . ' AND e.' . $q('award_id') . ' = r.' . $q('award_id') . ' AND e.' .
            $q('version') . ' = r.' . $q('version') . ' AND e.' . $q('encrypted_content') . ' = r.' .
            $q('encrypted_content'),
        );
        if ($after !== $before || $kept !== $before) {
            throw new LogicException('Transfer correction receipts did not copy exactly. Nothing was dropped.');
        }
        $schema->drop(self::EARLIER);
    }

    public static function receipts(CreateTable $table): void
    {
        $table->string('id', 26)->primary('stawr_pk_id')->notNull();
        $table->string('award_id', 26)->notNull();
        $table->string('credit_id', 26)->notNull();
        $table->string('actor_id', 36)->notNull();
        $table->integer('version')->notNull();
        $table->string('kind', 12)->notNull();
        $table->text('encrypted_content')->size('medium')->notNull();
        $table->string('created_at', 26)->notNull();
        $table->unique(['award_id', 'version'], 'stawr_award_version');
        $table->foreign('credit_id', 'stawr_credit_fk')->references('sis_academic_credits', 'id');
        $table->foreign('actor_id', 'stawr_actor_fk')->references('users', 'user_id');
    }

    public function down(): void
    {
        throw new LogicException('Keep every transfer correction receipt, including those of imported awards.');
    }
}
