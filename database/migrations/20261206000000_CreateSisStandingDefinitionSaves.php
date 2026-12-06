<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisStandingDefinitionSaves extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_standing_definition_saves', clear: true)) {
            $this->schema()->create('sis_standing_definition_saves', static function (CreateTable $t): void {
                $t->string('id', 26)->primary()->notNull();
                $t->string('definition_id', 26)->notNull();
                $t->string('actor_id', 36)->notNull();
                $t->text('protected_data')->notNull();
                $t->foreign('definition_id', 'ssds_definition_fk')->references('sis_standing_definitions', 'id');
                $t->foreign('actor_id', 'ssds_actor_fk')->references('users', 'user_id');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve original standing-definition save receipts until approved disposition.');
    }
}
