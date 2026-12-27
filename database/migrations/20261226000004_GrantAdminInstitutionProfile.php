<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class GrantAdminInstitutionProfile extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('The administrator institution grant requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            $permission = $sql->rows('sis_access_permissions', ['name' => 'admin:institution:configure'], 1)[0]
                ?? throw new LogicException('Create the institution profile authority first.');
            if ((int) $permission['is_system'] !== 1) {
                throw new LogicException('Institution profile authority conflicts with a custom permission.');
            }
            $role = $sql->rows('sis_access_roles', ['name' => 'admin'], 1)[0] ?? null;
            if ($role === null || (int) $role['is_system'] !== 1) {
                // No system administrator role to extend; custom roles are never changed here.
                return;
            }
            $pair = ['role_id' => $role['id'], 'permission_id' => $permission['id']];
            if ($sql->rows('sis_access_role_permissions', $pair, 1) === []) {
                $sql->insert('sis_access_role_permissions', ['id' => EntityId::generate()->value, ...$pair]);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Keep the institution profile authority on the system administrator role.');
    }
}
