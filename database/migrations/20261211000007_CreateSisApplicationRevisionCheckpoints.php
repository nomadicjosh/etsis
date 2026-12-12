<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisApplicationRevisionCheckpoints extends Migration
{
    public function up(): void
    {
        $this->schema()->create('sis_application_revision_checkpoints', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->text('sealed_data')->notNull();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained application revision checkpoints.');
    }
}
