<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisPaymentPlans extends Migration
{
    public function up(): void
    {
        foreach (
            [
                "sis_payment_plan_templates" => "templates",
                "sis_payment_plan_assignments" => "assignments",
                "sis_account_payment_plans" => "plans",
                "sis_payment_plan_requests" => "requests",
            ] as $name => $method
        ) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, [self::class, $method]);
            }
        }
    }
    private static function head(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->integer("version")->notNull();
        $t->string("event_id", 26)->notNull();
        $t->string("source_hash", 64)->notNull();
    }
    public static function templates(CreateTable $t): void
    {
        self::head($t);
        $t->string("name", 191)->notNull();
        $t->string("currency", 3)->notNull();
    }
    public static function assignments(CreateTable $t): void
    {
        self::head($t);
        $t->string("schedule_id", 26)->notNull();
        $t->unique(["schedule_id"], "payment_plan_schedule");
    }
    public static function plans(CreateTable $t): void
    {
        self::head($t);
        $t->string("bill_id", 26)->notNull();
        $t->string("status", 16)->notNull();
        $t->unique(["bill_id"], "account_payment_plan_bill");
    }
    public static function requests(CreateTable $t): void
    {
        self::head($t);
        $t->string("bill_id", 26)->notNull();
        $t->string("status", 16)->notNull();
        $t->index(["status", "id"], "payment_plan_request_queue");
    }
    public function down(): void
    {
        throw new LogicException(
            "Preserve accepted payment-plan publications and decisions.",
        );
    }
}
