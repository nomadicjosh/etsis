<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

final class AddSisFederalExchangeQueueIndex extends Migration
{
    public static function queue(AlterTable $table): void
    {
        $table->index(['year', 'id'], 'federal_year_page');
    }

    public function up(): void
    {
        $this->schema()->alter('sis_federal_exchanges', self::queue(...));
    }

    public function down(): void
    {
        throw new LogicException('Keep the exchange queue lookup index while its application queries are installed.');
    }
}
