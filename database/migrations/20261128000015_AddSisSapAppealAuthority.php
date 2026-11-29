<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class AddSisSapAppealAuthority extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('A database connection is required.');
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            ['appeal' => 'Review private SAP appeals and publish recovery decisions or plans.'] as $key => $description
        ) {
            $name = 'sis:aid:sap:' . $key;
            $p = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($p !== null && (int) $p['is_system'] !== 1) {
                throw new LogicException('SAP authority conflicts with a custom permission.');
            }
            $id = $p['id'] ?? EntityId::generate()->value;
            if ($p === null) {
                $sql->insert('sis_access_permissions', [
                'id' => $id, 'name' => $name, 'description' => $description, 'is_system' => 1,
                ]);
            }
            if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $id, 'descendant_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve SAP outcome and notice history.');
    }
}
