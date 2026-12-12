<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAdvisingRecoveryCopies extends Migration
{
    public function up(): void
    {
        $this->schema()->create('sis_advising_recovery_copies', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->string('kind', 16)->notNull();
            $table->string('record_id', 26)->notNull();
            $table->text('sealed_data')->size('medium')->notNull();
            $table->unique(['kind', 'record_id'], 'sarc_record');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained advising recovery copies.');
    }
}
