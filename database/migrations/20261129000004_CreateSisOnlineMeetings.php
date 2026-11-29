<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisOnlineMeetings extends Migration
{
    public static function connections(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("provider", 12)->notNull();
        $t->string("created_operation_id", 26)->unique()->notNull();
        $t->integer("version")->notNull();
        $t->string("actor_id", 26)->notNull();
        $t->string("operation_id", 26)->notNull();
        $t->string("updated_at", 27)->notNull();
        $t->text("protected_data")->notNull();
    }
    public static function policies(CreateTable $t): void
    {
        $t->string("section_id", 26)->primary()->notNull();
        $t->integer("version")->notNull();
        $t->string("actor_id", 26)->notNull();
        $t->string("operation_id", 26)->notNull();
        $t->string("updated_at", 27)->notNull();
        $t->text("protected_data")->notNull();
    }
    public static function meetings(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("booking_id", 26)->index()->notNull();
        $t->string("connection_id", 26)->index()->notNull();
        $t->string("occurrence_id", 26)->unique()->notNull();
        $t->string("section_id", 26)->index()->notNull();
        $t->integer("version")->notNull();
        $t->string("state", 20)->notNull();
        $t->string("desired", 12)->notNull();
        $t->string("requested_by", 26)->notNull();
        $t->string("next_at", 27)->notNull();
        $t->string("lease_token", 26);
        $t->string("operation_id", 26);
        $t->string("created_at", 27)->notNull();
        $t->string("updated_at", 27)->notNull();
        $t->text("protected_data")->notNull();
        $t->index(["state", "next_at"]);
    }
    public function up(): void
    {
        $schemas = [
            'sis_meeting_connections' => self::connections(...),
            'sis_meeting_policies' => self::policies(...),
            'sis_online_meetings' => self::meetings(...),
        ];
        foreach ($schemas as $name => $schema) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, $schema);
            }
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "Online meetings require a database connection.",
            );
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $name = "sis:scheduling:online";
            $r =
                $sql->rows("sis_access_permissions", ["name" => $name], 1)[0] ??
                null;
            if ($r !== null && (int) $r["is_system"] !== 1) {
                throw new LogicException(
                    "Online meeting permission conflicts with a custom definition.",
                );
            }
            $id = $r["id"] ?? EntityId::generate()->value;
            if ($r === null) {
                $sql->insert("sis_access_permissions", [
                    "id" => $id,
                    "name" => $name,
                    "description" =>
                        "Configure and reconcile private online class meetings.",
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
        });
    }
    public function down(): void
    {
        throw new LogicException(
            "Retain online meeting ownership and external-operation receipts.",
        );
    }
}
