<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAdmissionCaseworkRecoveryCopies extends Migration
{
    public function up(): void
    {
        foreach (['sis_admission_case_recovery_copies', 'sis_admission_checklist_recovery_copies'] as $name) {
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
        throw new LogicException('Preserve retained admissions casework recovery copies.');
    }
}
