<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Persistence\PortableTransactions;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisFederalExchanges extends Migration
{
    public static function exchanges(CreateTable $table): void
    {
        $table->string("id", 26)->primary()->notNull();
        $table->string("award_id", 26)->notNull();
        $table->string("student_id", 26)->notNull();
        $table->integer("year")->notNull();
        $table->string("document_id", 30)->notNull();
        $table->integer("version")->notNull();
        $table->string("event_id", 26)->notNull();
        $table->string("source_hash", 64)->notNull();
        $table->string("status", 24)->notNull();
        $table->unique("document_id", "federal_document_identity");
        $table->index(["award_id", "id"], "federal_award_page");
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable("sis_federal_exchanges", clear: true)) {
            $this->schema()->create(
                "sis_federal_exchanges",
                self::exchanges(...),
            );
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "Federal exchange permissions require the configured database connection.",
            );
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            foreach (
                [
                    "read" => "Read restricted federal exchange status and history.",
                    "submit" => "Prepare, hand off and record federal aid file exchanges.",
                    "resolve" => "Resolve controlled untransmitted federal file custody and release its fence.",
                ] as $key => $description
            ) {
                $name = "sis:aid:exchange:" . $key;
                $old =
                    $sql->rows(
                        "sis_access_permissions",
                        ["name" => $name],
                        1,
                    )[0] ?? null;
                if ($old !== null && (int) $old["is_system"] !== 1) {
                    throw new LogicException(
                        "Federal exchange authority conflicts with a custom permission.",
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
        });
    }

    public function down(): void
    {
        throw new LogicException(
            "Preserve federal file identities, custody decisions and original responses.",
        );
    }
}
