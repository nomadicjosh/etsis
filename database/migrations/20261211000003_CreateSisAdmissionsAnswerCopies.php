<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAdmissionsAnswerCopies extends Migration
{
    public function up(): void
    {
        foreach (['sis_form_submission_copies', 'sis_application_revision_copies'] as $name) {
            if ($this->schema()->hasTable($name, clear: true)) {
                continue;
            }
            $this->schema()->create($name, static function (CreateTable $table): void {
                $table->string('id', 26)->primary()->notNull();
                $table->text('sealed_data')->size('medium')->notNull();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained admissions answer recovery copies.');
    }
}
