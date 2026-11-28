<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisProcessorStatements extends Migration
{
    public function up(): void
    {
        if (
            !$this->schema()->hasTable("sis_processor_statements", clear: true)
        ) {
            $this->schema()->create("sis_processor_statements", [
                self::class,
                "table",
            ]);
        }
    }

    public static function table(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("owner_user_id", 26)->notNull()->index();
        $t->integer("version")->notNull();
        $t->string("payload_hash", 64)->notNull();
        $t->text("encrypted_payload")->size("medium")->notNull();
    }

    public function down(): void
    {
        throw new LogicException(
            "Remove reviewed working statements explicitly; preserve financial decisions.",
        );
    }
}
