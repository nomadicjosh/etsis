<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;
use Qubus\Expressive\Schema\AlterTable;

final class CreateSisPaymentSharing extends Migration
{
    public function up(): void
    {
        $definitions = [
            "sis_payer_links" => "links",
            "sis_payment_checkouts" => "checkouts",
            "sis_payment_receipts" => "receipts",
        ];
        foreach ($definitions as $name => $method) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, [self::class, $method]);
            }
        }
        foreach (["context_event_id", "payer_link_id"] as $column) {
            if (
                !in_array(
                    $column,
                    $this->schema()->getColumns(
                        "sis_portal_payments",
                        clear: true,
                    ),
                    true,
                )
            ) {
                $this->schema()->alter("sis_portal_payments", static function (
                    AlterTable $t,
                ) use ($column): void {
                    $t->string($column, 26);
                });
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
    public static function links(CreateTable $t): void
    {
        self::head($t);
        $t->string("status", 16)->notNull();
        $t->string("token_hash", 64)->notNull();
        $t->text("sealed_token");
    }
    public static function checkouts(CreateTable $t): void
    {
        self::head($t);
        $t->string("account_id", 26)->notNull();
        $t->string("origin", 8)->notNull();
    }
    public static function receipts(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("payment_id", 26)->notNull();
        $t->string("recipient_kind", 8)->notNull();
        $t->string("status", 16)->notNull();
        $t->integer("version")->notNull();
        $t->string("attempt_id", 26)->notNull();
        $t->integer("attempts")->notNull();
        $t->decimal("due_at", 20, 0)->notNull();
        $t->decimal("lease_until", 20, 0)->notNull();
        $t->decimal("sent_at", 20, 0);
        $t->unique(
            ["payment_id", "recipient_kind"],
            "payment_receipt_recipient",
        );
        $t->index(["status", "due_at", "id"], "payment_receipt_work");
    }
    public function down(): void
    {
        throw new LogicException(
            "Preserve payer authorizations, checkout facts and delivery evidence.",
        );
    }
}
