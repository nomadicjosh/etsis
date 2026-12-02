<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

final class AddSisPellReportingQueueIndex extends Migration
{
    public static function queue(AlterTable $table): void
    {
        $table->index(['year', 'id'], 'pell_reporting_page');
    }

    public function up(): void
    {
        $this->schema()->alter('sis_pell_awards', self::queue(...));
    }

    public function down(): void
    {
        throw new LogicException('Keep the reporting lookup index while its bounded queue is installed.');
    }
}
