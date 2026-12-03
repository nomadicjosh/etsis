<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

final class AddSisTimeSubmissionReceipts extends Migration
{
    public function up(): void
    {
        if (!in_array('encrypted_submission', $this->schema()->getColumns('sis_timesheets', clear: true), true)) {
            $this->schema()->alter('sis_timesheets', static function (AlterTable $table): void {
                // Null preserves an earlier submission whose actor and request are unknown.
                $table->text('encrypted_submission');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve original time submission receipts and subsequent decisions.');
    }
}
