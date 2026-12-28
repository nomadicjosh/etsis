<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Staff decisions behind yearly 1098-T figures: whether a manual charge is qualified tuition or a fee, per-student
 * year adjustments (an IRS exception, or a half-time or graduate answer the records cannot give) and the filer
 * details, and a record of each filer export with its reason. Every decision is appended with its actor, time and
 * sealed reason; the latest sequence is current.
 */
final class CreateSisTaxFormFigures extends Migration
{
    public function up(): void
    {
        if (!$this->getAdapter() instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Tax form figures require a database connection.');
        }
        if (!$this->schema()->hasTable('sis_tax_charge_classifications', clear: true)) {
            $this->schema()->create('sis_tax_charge_classifications', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('account_id', 26)->notNull();
                $t->string('operation_id', 26)->notNull();
                $t->integer('sequence')->notNull();
                $t->integer('qualified')->size('tiny')->notNull();
                $t->string('actor_id', 36)->notNull();
                $t->string('recorded_at', 20)->notNull();
                $t->text('sealed_reason')->notNull();
                $t->unique(['account_id', 'operation_id', 'sequence'], 'stcc_sequence');
                $t->foreign('account_id', 'stcc_account_fk')->references('sis_student_accounts', 'id');
            });
        }
        if (!$this->schema()->hasTable('sis_tax_form_adjustments', clear: true)) {
            $this->schema()->create('sis_tax_form_adjustments', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('student_id', 26)->notNull();
                $t->integer('tax_year')->notNull();
                $t->integer('sequence')->notNull();
                $t->string('exclusion', 24);
                $t->integer('half_time')->size('tiny');
                $t->integer('graduate')->size('tiny');
                $t->string('actor_id', 36)->notNull();
                $t->string('recorded_at', 20)->notNull();
                $t->text('sealed_reason')->notNull();
                $t->unique(['student_id', 'tax_year', 'sequence'], 'stfa_sequence');
                $t->foreign('student_id', 'stfa_student_fk')->references('sis_students', 'id');
            });
        }
        if (!$this->schema()->hasTable('sis_tax_form_exports', clear: true)) {
            $this->schema()->create('sis_tax_form_exports', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->integer('tax_year')->notNull();
                $t->integer('form_count')->notNull();
                $t->string('actor_id', 36)->notNull();
                $t->string('recorded_at', 20)->notNull();
                $t->text('sealed_reason')->notNull();
                $t->index(['tax_year', 'id'], 'stfe_year');
            });
        }
        if (!$this->schema()->hasTable('sis_tax_filer', clear: true)) {
            $this->schema()->create('sis_tax_filer', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->integer('version')->notNull();
                $t->text('sealed_data')->notNull();
                $t->string('updated_by', 36)->notNull();
                $t->string('updated_at', 20)->notNull();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve recorded 1098-T decisions and filer details.');
    }
}
