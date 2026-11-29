<?php

declare(strict_types=1);

use Domain\Aid\Service\IsirAuthority;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class AddSisIsirResolutionPermission extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('ISIR duties require a database connection.');
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        $old = $sql->rows('sis_access_permissions', ['name' => IsirAuthority::RESOLVE], 1)[0] ?? null;
        if ($old !== null && (int) $old['is_system'] !== 1) {
            throw new LogicException('ISIR authority conflicts with a custom permission.');
        }
        $id = $old['id'] ?? EntityId::generate()->value;
        if ($old === null) {
            $sql->insert('sis_access_permissions', [
                'id' => $id, 'name' => IsirAuthority::RESOLVE,
                'description' => 'Review restricted ISIR conflicts and external C-flag resolutions.', 'is_system' => 1,
            ]);
        }
        if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
            $sql->insert('sis_access_implications', [
                'id' => EntityId::generate()->value, 'ancestor_id' => $id, 'descendant_id' => $id,
            ]);
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve recorded ISIR source-review authority.');
    }
}
