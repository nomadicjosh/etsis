<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisOnlineMeetingHosts extends Migration
{
    public static function definition(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("person_id", 26)->index()->notNull();
        $t->string("connection_id", 26)->index()->notNull();
        $t->string("host_key", 64)->unique()->notNull();
        $t->integer("version")->notNull();
        $t->string("actor_id", 26)->notNull();
        $t->string("operation_id", 26)->notNull();
        $t->string("updated_at", 27)->notNull();
        $t->text("protected_data")->notNull();
        $t->unique(["person_id", "connection_id"], "smh_person_connection_uq");
    }
    public function up(): void
    {
        if (!$this->schema()->hasTable("sis_meeting_hosts", clear: true)) {
            $this->schema()->create("sis_meeting_hosts", self::definition(...));
        }
    }
    public function down(): void
    {
        throw new LogicException(
            "Preserve instructor meeting host links and accepted meeting receipts.",
        );
    }
}
