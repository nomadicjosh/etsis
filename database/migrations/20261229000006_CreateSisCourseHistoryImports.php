<?php

declare(strict_types=1);

use Infrastructure\Persistence\Migration\PortableView;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Past course grades and transfer credit imported from another system. sis_course_history_imports holds the current
 * state of each imported row from a named source; its history is an imported-course-history stream in the event
 * table. Nothing there counts until staff verify it. Verification writes imported academic credit:
 * sis_imported_course_credits names institutional credit that has no registration behind it, and
 * sis_imported_transfer_awards names transfer credit accepted without an equivalency rule. The transfer source view
 * gains the imported awards so every transfer reader sees them.
 */
final class CreateSisCourseHistoryImports extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('Imported course history requires a connection.');
        }
        $schema = $this->schema();
        $required = ['sis_students', 'sis_terms', 'sis_courses', 'sis_academic_credits', 'sis_transfer_awards',
            'sis_internal_transfer_awards'];
        foreach ($required as $table) {
            if (!$schema->hasTable($table, clear: true)) {
                throw new LogicException('Create the student, term, course, credit and transfer tables first.');
            }
        }
        if (!$schema->hasTable('sis_course_history_imports', clear: true)) {
            $schema->create('sis_course_history_imports', self::imports(...));
        }
        if (!$schema->hasTable('sis_imported_course_credits', clear: true)) {
            $schema->create('sis_imported_course_credits', self::courseCredits(...));
        }
        if (!$schema->hasTable('sis_imported_transfer_awards', clear: true)) {
            $schema->create('sis_imported_transfer_awards', self::transferAwards(...));
        }
        $connection = $adapter->connection();
        if (PortableView::exists($connection, 'sis_transfer_sources')) {
            $connection->command('DROP VIEW ' . $connection->quoteIdentifier('sis_transfer_sources'));
        }
        $connection->command(self::viewSql($connection));
    }

    public static function imports(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        // course: a past grade taken here; transfer: credit earned elsewhere.
        $t->string('kind', 12)->notNull();
        $t->string('source', 80)->notNull();
        $t->string('external_id', 80)->notNull();
        $t->string('external_key', 80)->notNull();
        $t->string('job_id', 26)->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('assignment_id', 26)->notNull();
        $t->string('term_id', 26)->notNull();
        $t->string('course_id', 26)->notNull();
        $t->integer('attempted_milli')->notNull();
        $t->string('grade_code', 12)->notNull();
        $t->string('institution_name', 191);
        $t->string('institution_code', 96);
        $t->string('institution_id', 26);
        $t->string('external_course_code', 96);
        $t->string('external_course_title', 191);
        $t->string('recorded_grade', 40);
        $t->string('completed_on', 10);
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('content_hash', 64)->notNull();
        $t->string('imported_by', 36)->notNull();
        $t->integer('imported_at')->notNull();
        $t->integer('updated_at')->notNull();
        $t->string('decided_by', 36);
        $t->integer('decided_at');
        $t->string('credit_id', 26);
        $t->unique(['kind', 'source', 'external_key'], 'chi_source_key');
        $t->index(['state', 'student_id', 'id'], 'chi_state');
        $t->index(['job_id', 'state', 'student_id'], 'chi_job');
        $t->index(['student_id', 'state'], 'chi_student');
        $t->foreign('student_id', 'chi_student_fk')->references('sis_students', 'id');
        $t->foreign('term_id', 'chi_term_fk')->references('sis_terms', 'id');
        $t->foreign('course_id', 'chi_course_fk')->references('sis_courses', 'id');
    }

    public static function courseCredits(CreateTable $t): void
    {
        // The id is the imported-course-history record; the credit row's source_id names it.
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('credit_id', 26)->notNull();
        $t->string('term_id', 26)->notNull();
        $t->unique(['credit_id'], 'icc_credit_once');
        $t->index(['student_id', 'id'], 'icc_student');
        $t->foreign('student_id', 'icc_student_fk')->references('sis_students', 'id');
        $t->foreign('credit_id', 'icc_credit_fk')->references('sis_academic_credits', 'id');
        $t->foreign('term_id', 'icc_term_fk')->references('sis_terms', 'id');
    }

    public static function transferAwards(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('credit_id', 26)->notNull();
        $t->string('term_id', 26)->notNull();
        $t->string('completed_on', 10)->notNull();
        $t->string('lineage_hash', 64)->notNull();
        $t->unique(['credit_id'], 'ita_credit_once');
        $t->index(['student_id', 'id'], 'ita_student');
        $t->foreign('student_id', 'ita_student_fk')->references('sis_students', 'id');
        $t->foreign('credit_id', 'ita_credit_fk')->references('sis_academic_credits', 'id');
        $t->foreign('term_id', 'ita_term_fk')->references('sis_terms', 'id');
    }

    public static function viewSql(Connection $connection): string
    {
        $q = $connection->quoteIdentifier(...);
        $common = implode(', ', array_map($q, ['id', 'student_id', 'credit_id', 'term_id', 'completed_on']));
        $plain = static fn(string $table, string $kind): string => ' UNION ALL SELECT ' . $common .
            ', ' . PortableView::nullString($connection, 26) . ' AS ' . $q('equivalency_id') .
            ', ' . PortableView::nullString($connection, 10) . ' AS ' . $q('corrected_completed_on') .
            ", '" . $kind . "' AS " . $q('source_kind') . ' FROM ' . $q($table);
        return 'CREATE VIEW ' . $q('sis_transfer_sources') . ' AS SELECT ' . $common . ', ' . $q('equivalency_id') .
        ', ' . $q('corrected_completed_on') . ", 'external' AS " . $q('source_kind') . ' FROM ' .
        $q('sis_transfer_awards') . $plain('sis_internal_transfer_awards', 'same_institution') .
        $plain('sis_imported_transfer_awards', 'imported');
    }

    public function down(): void
    {
        throw new LogicException(
            'Keep imported course history and imported credit; their history is in the event table.',
        );
    }
}
