<?php

declare(strict_types=1);

namespace Tests\Support\Modules;

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateFictionalModuleSettings extends Migration
{
    public function up(): void
    {
        $this->schema()->create('fictional_module_settings', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
        });
    }

    public function down(): void
    {
        $this->schema()->drop('fictional_module_settings');
    }
}
