<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Term census dates and census enrollment snapshots. A term may have one census date. After the end of that day, a
 * scheduled run records each student's registered credits and load as they were recorded at that moment, in batches
 * held in a staging table, then publishes the whole snapshot at once. A published snapshot is a support and reporting
 * record: it is never changed, and later registrations, drops or corrections do not alter it.
 */
final class CreateSisTermCensus extends Migration
{
    public function up(): void
    {
        if (!$this->getAdapter() instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Term census records require a database connection.');
        }
        if (!$this->schema()->hasTable('sis_term_census_dates', clear: true)) {
            $this->schema()->create('sis_term_census_dates', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('census_on', 10);
                $t->integer('version')->notNull();
                $t->string('updated_by', 36)->notNull();
                $t->string('updated_at', 20)->notNull();
                $t->foreign('id', 'stcd_term_fk')->references('sis_terms', 'id');
            });
        }
        if (!$this->schema()->hasTable('sis_term_census_snapshots', clear: true)) {
            $this->schema()->create('sis_term_census_snapshots', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('term_id', 26)->notNull();
                $t->string('census_on', 10)->notNull();
                $t->string('census_at', 25)->notNull();
                $t->string('timezone', 64)->notNull();
                $t->string('status', 12)->notNull();
                $t->string('resume_after', 26);
                $t->integer('examined')->notNull();
                $t->integer('headcount');
                $t->string('started_at', 20)->notNull();
                $t->string('completed_at', 20);
                $t->unique(['term_id'], 'stcs_term');
                $t->foreign('term_id', 'stcs_term_fk')->references('sis_terms', 'id');
            });
        }
        foreach (['sis_term_census_staging' => 'stcg', 'sis_term_census_enrollments' => 'stce'] as $table => $key) {
            if ($this->schema()->hasTable($table, clear: true)) {
                continue;
            }
            $this->schema()->create($table, static function (CreateTable $t) use ($key): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('snapshot_id', 26)->notNull();
                $t->string('term_id', 26)->notNull();
                $t->string('term_code', 22)->notNull();
                $t->string('census_on', 10)->notNull();
                $t->string('student_id', 26)->notNull();
                $t->string('pursuit_id', 26);
                $t->string('program_code', 80);
                $t->string('program_title', 191);
                $t->string('status', 16)->notNull();
                $t->integer('credits_milli');
                $t->integer('enrollment_count')->notNull();
                $t->string('classification_code', 40);
                $t->string('classification_title', 120);
                $t->string('policy_source', 16);
                $t->unique(['snapshot_id', 'student_id'], $key . '_student');
                $t->index(['term_id', 'student_id'], $key . '_term');
                $t->foreign('snapshot_id', $key . '_snapshot_fk')->references('sis_term_census_snapshots', 'id');
                $t->foreign('student_id', $key . '_student_fk')->references('sis_students', 'id');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve recorded census dates and census enrollment snapshots.');
    }
}
