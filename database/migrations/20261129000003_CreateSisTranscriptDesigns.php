<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisTranscriptDesigns extends Migration
{
    public static function definition(CreateTable $t): void
    {
        $t->string("id", 26)->primary()->notNull();
        $t->string("code", 40)->unique()->notNull();
        $t->integer("version")->notNull();
        $t->string("event_id", 26)->notNull();
        $t->string("source_hash", 64)->notNull();
        $t->integer("active")->notNull();
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable("sis_transcript_designs", clear: true)) {
            $this->schema()->create(
                "sis_transcript_designs",
                self::definition(...),
            );
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "Transcript layouts require a database connection.",
            );
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $name = "sis:transcript:layouts";
            $row =
                $sql->rows("sis_access_permissions", ["name" => $name], 1)[0] ??
                null;
            if ($row !== null && (int) $row["is_system"] !== 1) {
                throw new LogicException(
                    "The transcript layout permission conflicts with a custom permission.",
                );
            }
            $id = $row["id"] ?? EntityId::generate()->value;
            if ($row === null) {
                $sql->insert("sis_access_permissions", [
                    "id" => $id,
                    "name" => $name,
                    "description" =>
                        "Design and publish institutional transcript layouts.",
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
            "Retain published transcript layouts and their document references.",
        );
    }
}
