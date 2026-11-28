<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisIsirIntake extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_isir_applications', clear: true)) {
            $this->schema()->create('sis_isir_applications', [self::class, 'applications']);
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "ISIR duties require a database connection.",
            );
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            [
                'read' => 'Read restricted ISIR intake and review records.',
                'import' => 'Queue and receive minimized ISIR source records.',
                'review' => 'Match existing people and record ISIR review dispositions.',
            ] as $suffix => $description
        ) {
            $name = "sis:isir:" . $suffix;
            $old =
            $sql->rows("sis_access_permissions", ["name" => $name], 1)[0] ??
            null;
            if ($old !== null && (int) $old["is_system"] !== 1) {
                throw new LogicException(
                    "ISIR authority conflicts with a custom permission.",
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

    public static function applications(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('version')->notNull();
        $t->string('event_id', 26)->notNull();
        $t->string('source_hash', 64)->notNull();
        $t->integer('latest_transaction')->notNull();
        $t->string('person_id', 26)->index();
        $t->string('disposition', 20)->notNull();
    }

    public function down(): void
    {
        throw new LogicException('Preserve ISIR source observations and review decisions.');
    }
}
