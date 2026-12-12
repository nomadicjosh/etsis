<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAnswerRequestRecoveryCopies extends Migration
{
    public function up(): void
    {
        $this->schema()->create('sis_answer_request_recovery_copies', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->string('application_id', 26)->notNull();
            $table->string('status', 20)->notNull();
            $table->text('sealed_data')->size('medium')->notNull();
            $table->index(['application_id', 'status', 'id'], 'sarrc_application_state');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained answer request recovery copies.');
    }
}
