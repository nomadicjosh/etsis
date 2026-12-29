<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Imported student records awaiting staff verification. Each row is the current state of one imported record from
 * a named source (source name plus the source's external ID); its history lives in the authoritative event table as
 * an imported-student-record stream. Nothing here is a student until staff verify it: the student and program rows
 * are created only at verification, so unverified records never reach registration, load, standing, census,
 * reporting or billing.
 */
final class CreateSisStudentImports extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        foreach (['sis_persons', 'sis_programs', 'sis_terms', 'sis_students'] as $required) {
            if (!$schema->hasTable($required, clear: true)) {
                throw new LogicException('Create the person, program, term and student tables first.');
            }
        }
        if (!$schema->hasTable('sis_student_imports', clear: true)) {
            $schema->create('sis_student_imports', self::imports(...));
        }
    }

    public static function imports(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('source', 80)->notNull();
        $t->string('external_id', 80)->notNull();
        // Lower-case source identity: one record per source and external ID, whatever its letter case.
        $t->string('external_key', 80)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->integer('person_created')->notNull();
        $t->string('program_id', 26)->notNull();
        $t->string('start_term_id', 26)->notNull();
        $t->string('status', 12)->notNull();
        $t->string('end_term_id', 26);
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('content_hash', 64)->notNull();
        $t->string('job_id', 26)->notNull();
        $t->string('imported_by', 36)->notNull();
        $t->integer('imported_at')->notNull();
        $t->integer('updated_at')->notNull();
        $t->string('decided_by', 36);
        $t->integer('decided_at');
        $t->string('student_id', 26);
        $t->string('assignment_id', 26);
        $t->unique(['source', 'external_key'], 'stu_imp_source_key');
        $t->index(['state', 'id'], 'stu_imp_state');
        $t->index(['job_id', 'state'], 'stu_imp_job');
        $t->index(['person_id', 'state'], 'stu_imp_person');
        $t->foreign('person_id', 'stu_imp_person_fk')->references('sis_persons', 'id');
        $t->foreign('program_id', 'stu_imp_program_fk')->references('sis_programs', 'id');
        $t->foreign('start_term_id', 'stu_imp_term_fk')->references('sis_terms', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Keep imported student records; their history is in the event table.');
    }
}
