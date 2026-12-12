<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisFinanceRecoveryCopies extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_finance_recovery_copies', clear: true)) {
            $this->schema()->create('sis_finance_recovery_copies', static function (CreateTable $table): void {
                $table->string('id', 26)->primary()->notNull();
                $table->text('sealed_row')->notNull();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained finance recovery copies.');
    }
}
