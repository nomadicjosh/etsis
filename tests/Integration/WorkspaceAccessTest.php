<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Domain\Access\AccessDefinition;
use Domain\Access\Enum\{DefinitionKind, GrantKind};
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use SisFixture;

final class WorkspaceAccessTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261202000003_RemovePortalWorkspaceGrants.php';
    }

    public static function roles(): iterable
    {
        foreach (
            ['parent' => false, 'student' => false, 'user' => false, 'staff' => true,
            'faculty' => true, 'manager' => true, 'admin' => true, 'super' => true] as $role => $allowed
        ) {
            yield $role => [$role, $allowed];
        }
    }

    #[DataProvider('roles')]
    public function testWorkspaceEntryAndCandidateQueriesAgreeForCurrentRoles(string $role, bool $allowed): void
    {
        $s = new SisFixture();
        $r = new SqlAccessRepository($s->sql);
        $user = $s->user();
        $r->assign(GrantKind::UserRole, $user, $r->roleNamed($role)->id, true);
        self::assertSame($allowed, $r->allows($user->value, 'admin:dashboard'));
        self::assertSame($allowed ? [$user->value] : [], $r->allowedUsers([$user], 'admin:dashboard'));
        // Owner profile authority remains available to portal commands.
        self::assertTrue($r->allows($user->value, 'admin:profile'));
        $s->sql->update('users', ['sign_in_enabled' => 0], ['user_id' => $user->value]);
        self::assertFalse($r->allows($user->value, 'admin:dashboard'));
    }

    public function testStalePortalRoleAndDirectOrInheritedGrantsDoNotBypassTheWorkspaceBoundary(): void
    {
        $s = new SisFixture();
        $r = new SqlAccessRepository($s->sql);
        $dashboard = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'admin:dashboard'])['id']);
        $admin = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'admin'])['id']);
        $custom = new AccessDefinition(EntityId::generate(), 'fictional-news-reader', 'Fictional reader', false);
        $r->add(DefinitionKind::Role, $custom);
        foreach (['parent', 'student', 'user'] as $name) {
            $user = $s->user();
            $role = $r->roleNamed($name)->id;
            $r->assign(GrantKind::UserRole, $user, $role, true);
            $r->assign(GrantKind::RolePermission, $role, $dashboard, true);
            $r->assign(GrantKind::RolePermission, $role, $admin, true);
            $r->assign(GrantKind::UserPermission, $user, $admin, true);
            $r->assign(GrantKind::UserRole, $user, $custom->id, true);
            self::assertFalse($r->allows($user->value, 'admin:dashboard'));
            self::assertSame([], $r->allowedUsers([$user], 'admin:dashboard'));
            self::assertTrue($r->allows($user->value, 'admin:profile'));
            $r->assign(GrantKind::UserRole, $user, $r->roleNamed('staff')->id, true);
            self::assertTrue($r->allows($user->value, 'admin:dashboard'));
            $r->assign(GrantKind::UserRole, $user, $r->roleNamed('staff')->id, false);
            self::assertFalse($r->allows($user->value, 'admin:dashboard'));
        }
        $user = $s->user();
        $r->assign(GrantKind::UserRole, $user, $custom->id, true);
        $r->assign(GrantKind::RolePermission, $custom->id, $admin, true);
        self::assertTrue($r->allows($user->value, 'admin:dashboard'));
        $r->assign(GrantKind::RolePermission, $custom->id, $admin, false);
        self::assertFalse($r->allows($user->value, 'admin:dashboard'));
    }

    public function testMigrationRemovesOnlyTheThreeObsoleteGrantsAndIsIdempotent(): void
    {
        $s = new SisFixture();
        $r = new SqlAccessRepository($s->sql);
        $dashboard = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'admin:dashboard'])['id']);
        foreach (['parent', 'student', 'user'] as $name) {
            $r->assign(GrantKind::RolePermission, $r->roleNamed($name)->id, $dashboard, true);
        }
        $keep = array_values(array_filter($s->sql->rows('sis_access_role_permissions'), static fn(array $row): bool =>
            $row['permission_id'] !== $dashboard->value || !in_array($row['role_id'], array_map(
                static fn(string $name): string => $r->roleNamed($name)->id->value,
                ['parent', 'student', 'user']
            ), true)));
        $tables = ['users', 'sis_access_roles', 'sis_access_permissions', 'sis_access_user_roles',
            'sis_access_user_permissions', 'sis_access_implications', 'sis_history_events'];
        $before = array_map($s->sql->rows(...), $tables);
        $migration = new \RemovePortalWorkspaceGrants('20261202000003');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        self::assertSame($keep, $s->sql->rows('sis_access_role_permissions'));
        $migration->up();
        self::assertSame($keep, $s->sql->rows('sis_access_role_permissions'));
        self::assertSame($before, array_map($s->sql->rows(...), $tables));
        $this->expectException(\LogicException::class);
        $migration->down();
    }
}
