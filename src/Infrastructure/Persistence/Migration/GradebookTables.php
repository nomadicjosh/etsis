<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Migration;

use Qubus\Expressive\Schema\CreateTable;

/** The current enrollment projection can disappear on an early drop. Marks retain its immutable identifier. */
final class GradebookTables
{
    // Renamed archives retain the original primary key index names on PostgreSQL.
    public static function scores(CreateTable $table): void
    {
        $table->string('id', 26)->primary('sis_score_attempt_pk')->notNull();
        $table->string('assignment_id', 26)->notNull();
        $table->string('student_id', 26)->notNull();
        $table->string('enrollment_id', 26)->notNull();
        $table->integer('earned_hundredths');
        $table->integer('version')->notNull();
        $table->integer('excused')->notNull()->defaultValue(0);
        $table->unique(['assignment_id', 'enrollment_id'], 'sis_score_attempt_uq');
        $table->foreign('assignment_id', 'sis_score_task_fk')->references('sis_assignments', 'id');
        $table->foreign('student_id', 'sis_score_student_fk')->references('sis_students', 'id');
    }

    public static function attendance(CreateTable $table): void
    {
        $table->string('id', 26)->primary('sis_mark_attempt_pk')->notNull();
        $table->string('section_id', 26)->notNull();
        $table->string('student_id', 26)->notNull();
        $table->string('enrollment_id', 26)->notNull();
        $table->string('held_on', 10)->notNull();
        $table->string('status', 12)->notNull();
        $table->integer('version')->notNull()->defaultValue(1);
        $table->unique(['enrollment_id', 'held_on'], 'sis_mark_attempt_uq');
        $table->foreign('section_id', 'sis_mark_section_fk')->references('sis_sections', 'id');
        $table->foreign('student_id', 'sis_mark_student_fk')->references('sis_students', 'id');
    }
}
