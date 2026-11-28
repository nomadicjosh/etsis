<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisInstitutionalAid extends Migration
{
    public function up(): void
    {
        foreach (
            ["sis_aid_funds" => "funds", "sis_aid_packages" => "packages"] as $name => $method
        ) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, [self::class, $method]);
            }
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "Aid duties require a database connection.",
            );
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            [
                "read" => "Read institutional aid packages.",
                "manage" => "Publish institutional award types.",
                "award" => "Offer and withdraw institutional aid packages.",
                "disburse" => "Disburse and return accepted institutional aid.",
            ] as $suffix => $description
        ) {
            $name = "sis:aid:" . $suffix;
            $old =
            $sql->rows("sis_access_permissions", ["name" => $name], 1)[0] ??
            null;
            if ($old !== null && (int) $old["is_system"] !== 1) {
                throw new LogicException(
                    "Aid authority conflicts with a custom permission.",
                );
            }
            $id = $old["id"] ?? EntityId::generate()->value;
            if ($old === null) {
                $sql->insert("sis_access_permissions", [
                    "id" => $id,
                    "name" => $name,
                    "description" => $description,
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
    }

    private static function header(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->integer("version")->notNull();
        $t->string("event_id", 26)->notNull();
        $t->string("source_hash", 64)->notNull();
        $t->string("currency", 3)->notNull();
    }

    public static function funds(CreateTable $t): void
    {
        self::header($t);
        $t->string("name", 191)->notNull();
    }

    public static function packages(CreateTable $t): void
    {
        self::header($t);
        $t->string("account_id", 26)->notNull()->index();
        $t->string("student_id", 26)->notNull()->index();
        $t->string("term_id", 26)->notNull();
        $t->string("status", 16)->notNull();
    }

    public function down(): void
    {
        throw new LogicException(
            "Preserve aid offers, student decisions and financial history.",
        );
    }
}
