<?php

declare(strict_types=1);

use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;

final class RemovePortalWorkspaceGrants extends Migration
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Workspace grant correction requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            $permission = $sql->rows('sis_access_permissions', ['name' => 'admin:dashboard'], 1)[0] ?? null;
            if ($permission === null) {
                return;
            }
            foreach (['parent', 'student', 'user'] as $name) {
                $role = $sql->rows('sis_access_roles', ['name' => $name], 1)[0] ?? null;
                if ($role !== null) {
                    $sql->execute('DELETE FROM ' . $sql->quote('sis_access_role_permissions')
                        . ' WHERE ' . $sql->quote('role_id') . ' = ? AND '
                        . $sql->quote('permission_id') . ' = ?', [$role['id'], $permission['id']]);
                }
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Portal-only roles must not regain workspace access.');
    }
}
