<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisGraduationReportIndex extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_graduation_report_index', clear: true)) {
            $this->schema()->create('sis_graduation_report_index', self::define(...));
        }
    }

    public static function define(CreateTable $table): void
    {
        $table->string('id', 26)->primary()->notNull();
        $table->string('student_id', 26)->notNull();
        $table->string('person_id', 26)->notNull();
        $table->string('status', 24)->notNull();
        $table->integer('ever_awarded')->notNull();
        $table->string('credential_id', 26);
        $table->string('awarded_on', 10);
        $table->string('credential_title', 200);
        $table->string('honors', 200);
        $table->string('program_id', 26);
        $table->string('program_code', 100);
        $table->string('program_title', 300);
        $table->string('term_id', 26);
        $table->string('term_code', 100);
        $table->integer('position')->notNull();
        $table->string('head_hash', 64)->notNull();
        $table->string('source_hash', 64)->notNull();
        $table->text('sealed_state')->size('medium')->notNull();
        $table->index(['student_id', 'id'], 'sgri_student_page');
        $table->index(['status', 'awarded_on', 'id'], 'sgri_status_award');
    }

    public function down(): void
    {
        throw new LogicException(
            'Reconstruct graduation reporting from verified history; preserve recorded decisions.',
        );
    }
}
