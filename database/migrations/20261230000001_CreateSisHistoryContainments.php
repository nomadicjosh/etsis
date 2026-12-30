<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Incident containment for protected event history. A row in sis_history_containments makes the event store refuse
 * new appends to that one stream while reads and every other stream keep working. These are support tables, not a
 * second event store: the containment log keeps who contained or released a stream, why and when.
 */
final class CreateSisHistoryContainments extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_history_streams', clear: true)) {
            throw new LogicException('Create the protected event history tables first.');
        }
        if (!$schema->hasTable('sis_history_containments', clear: true)) {
            $schema->create('sis_history_containments', self::containments(...));
        }
        if (!$schema->hasTable('sis_history_containment_log', clear: true)) {
            $schema->create('sis_history_containment_log', self::log(...));
        }
    }

    public static function containments(CreateTable $t): void
    {
        $t->string('stream_id', 26)->primary()->notNull();
        $t->string('stream_type', 191)->notNull();
        $t->string('log_id', 26)->notNull();
        $t->integer('contained_at')->notNull();
        $t->index(['stream_type', 'stream_id'], 'shc_type');
        $t->foreign('stream_id', 'shc_stream_fk')->references('sis_history_streams', 'id');
    }

    public static function log(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('stream_id', 26)->notNull();
        $t->string('action', 20)->notNull();
        $t->string('reason', 500)->notNull();
        $t->string('operator', 80)->notNull();
        $t->integer('recorded_at')->notNull();
        $t->index(['stream_id', 'recorded_at'], 'shcl_stream');
        $t->foreign('stream_id', 'shcl_stream_fk')->references('sis_history_streams', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Keep the containment record; release contained streams with sis:history:contain.');
    }
}
