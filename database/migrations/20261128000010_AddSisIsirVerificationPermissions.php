<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class AddSisIsirVerificationPermissions extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException(
                "ISIR duties require a database connection.",
            );
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            [
                'verify' => 'Record and correct restricted ISIR verification actions.',
                'report' => 'Record actual FAFSA identity-reporting receipts.',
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

    public function down(): void
    {
        throw new LogicException('Preserve ISIR source observations and review decisions.');
    }
}
