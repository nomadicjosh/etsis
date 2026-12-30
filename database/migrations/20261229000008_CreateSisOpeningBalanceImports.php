<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Opening balances imported from another system. Each row holds one student's whole balance in that system for a
 * term and currency, with the source, its row ID, the worksheet and the other system's cutover date. Its history is
 * an imported-opening-balance stream in the event table. Nothing here is on a student account until staff verify
 * it; verification posts one balance brought forward through the student account's own history.
 */
final class CreateSisOpeningBalanceImports extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        foreach (['sis_students', 'sis_terms', 'sis_student_accounts', 'sis_ledger_accounts'] as $table) {
            if (!$schema->hasTable($table, clear: true)) {
                throw new LogicException('Create the student, term and account tables first.');
            }
        }
        if (!$schema->hasTable('sis_opening_balance_imports', clear: true)) {
            $schema->create('sis_opening_balance_imports', self::imports(...));
        }
    }

    public static function imports(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('source', 80)->notNull();
        $t->string('external_id', 80)->notNull();
        $t->string('external_key', 80)->notNull();
        $t->string('job_id', 26)->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('term_id', 26)->notNull();
        $t->string('currency', 3)->notNull();
        // Exact minor units: positive is owed to the school, negative is a credit balance.
        $t->integer('amount_minor')->notNull();
        $t->string('as_of', 10)->notNull();
        $t->string('memo', 191);
        $t->string('counterpart_id', 26);
        $t->string('worksheet', 80)->notNull();
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('content_hash', 64)->notNull();
        $t->string('imported_by', 36)->notNull();
        $t->integer('imported_at')->notNull();
        $t->integer('updated_at')->notNull();
        $t->string('decided_by', 36);
        $t->integer('decided_at');
        $t->string('account_id', 26);
        $t->string('operation_id', 26);
        $t->unique(['source', 'external_key'], 'obi_source_key');
        $t->index(['state', 'student_id', 'id'], 'obi_state');
        $t->index(['job_id', 'state', 'student_id'], 'obi_job');
        $t->index(['student_id', 'state'], 'obi_student');
        $t->foreign('student_id', 'obi_student_fk')->references('sis_students', 'id');
        $t->foreign('term_id', 'obi_term_fk')->references('sis_terms', 'id');
        $t->foreign('counterpart_id', 'obi_counterpart_fk')->references('sis_ledger_accounts', 'id');
        $t->foreign('account_id', 'obi_account_fk')->references('sis_student_accounts', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Keep imported opening balances; their history is in the event table.');
    }
}
