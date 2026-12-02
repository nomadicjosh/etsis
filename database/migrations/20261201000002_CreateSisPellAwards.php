<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisPellAwards extends Migration
{
    public static function awards(CreateTable $table): void
    {
        $table->string("id", 26)->primary()->notNull();
        $table->string("student_id", 26)->notNull();
        $table->integer("year")->notNull();
        $table->integer("version")->notNull();
        $table->string("event_id", 26)->notNull();
        $table->string("source_hash", 64)->notNull();
        $table->string("status", 24)->notNull();
        $table->unique(["student_id", "year"], "pell_award_year");
        $table->index(["student_id", "id"], "pell_award_student");
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable("sis_pell_awards", clear: true)) {
            $this->schema()->create("sis_pell_awards", self::awards(...));
        }
    }

    public function down(): void
    {
        throw new LogicException(
            "Preserve actual Pell award decisions and their original sources.",
        );
    }
}
