<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisTuitionRefunds extends Migration
{
    public function up(): void
    {
        foreach (["policies", "assignments", "cases"] as $kind) {
            $table = "sis_tuition_refund_" . $kind;
            if (!$this->schema()->hasTable($table, clear: true)) {
                $this->schema()->create($table, [self::class, $kind]);
            }
        }
    }
    public static function policies(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("name", 191)->notNull();
        self::head($t);
    }
    public static function assignments(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("scope", 16)->notNull();
        $t->string("scope_id", 26)->notNull();
        self::head($t);
        $t->unique(["scope", "scope_id"], "tuition_refund_scope");
    }
    private static function head(CreateTable $t): void
    {
        $t->integer("version")->notNull();
        $t->string("event_id", 26)->notNull();
        $t->string("source_hash", 64)->notNull();
    }
    public static function cases(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("bill_id", 26)->notNull();
        $t->string("status", 16)->notNull();
        $t->string("source_hash", 64)->notNull();
        $t->index(["status", "id"], "tuition_refund_queue");
        $t->index(["bill_id", "id"], "tuition_refund_bill");
    }
    public function down(): void
    {
        throw new LogicException(
            "Preserve refund publications, assignments and credit decisions.",
        );
    }
}
