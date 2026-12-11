<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisGradeCertificationViews extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_grade_certification_views', clear: true)) {
            $this->schema()->create('sis_grade_certification_views', static function (CreateTable $table): void {
                $table->string('id', 26)->primary()->notNull();
                $table->string('section_id', 26)->notNull();
                $table->integer('position')->notNull();
                $table->string('recorded_at', 32)->notNull();
                $table->integer('student_count')->notNull();
                $table->integer('history_gaps')->notNull();
                $table->string('source_hash', 64)->notNull();
                $table->index(['section_id', 'position'], 'sgcv_section_pos');
            });
        }
    }

    public function down(): void
    {
        $this->schema()->drop('sis_grade_certification_views');
    }
}
