<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAdmissionFollowUpRecoveryCopies extends Migration
{
    public function up(): void
    {
        $this->schema()->create('sis_admission_follow_up_recovery_copies', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->string('application_id', 26)->notNull();
            $table->string('area', 20)->notNull();
            $table->string('status', 12)->notNull();
            $table->text('sealed_data')->size('medium')->notNull();
            $table->index(['application_id', 'area', 'status'], 'safrc_active_area');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained admissions follow-up recovery copies.');
    }
}
