<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisProcessorSettlements extends Migration
{
    public function up(): void
    {
        if (
            !$this->schema()->hasTable("sis_processor_settlements", clear: true)
        ) {
            $this->schema()->create("sis_processor_settlements", [
                self::class,
                "table",
            ]);
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "Settlement authority requires a database connection.",
            );
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        $name = "sis:payments:reconcile";
        $permission =
        $sql->rows("sis_access_permissions", ["name" => $name], 1)[0] ??
        null;
        if ($permission !== null && (int) $permission["is_system"] !== 1) {
            throw new LogicException(
                "Settlement authority conflicts with a custom permission.",
            );
        }
        $id = $permission["id"] ?? EntityId::generate()->value;
        if ($permission === null) {
            $sql->insert("sis_access_permissions", [
                "id" => $id,
                "name" => $name,
                "description" =>
                    "Reconcile provider costs, credits and matched bank payouts with finance duties.",
                "is_system" => 1,
            ]);
        }
        if (
            $sql->rows(
                "sis_access_implications",
                ["ancestor_id" => $id, "descendant_id" => $id],
                1,
            ) === []
        ) {
            $sql->insert("sis_access_implications", [
                "id" => EntityId::generate()->value,
                "ancestor_id" => $id,
                "descendant_id" => $id,
            ]);
        }
    }

    public static function table(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->integer("version")->notNull();
        $t->string("event_id", 26)->notNull();
        $t->string("source_hash", 64)->notNull();
        $t->string("currency", 3)->notNull();
        $t->string("kind", 16)->notNull();
        $t->string("state", 16)->notNull();
        $t->string("journal_id", 26);
    }

    public function down(): void
    {
        throw new LogicException(
            "Preserve accepted settlement decisions and their financial sources.",
        );
    }
}
