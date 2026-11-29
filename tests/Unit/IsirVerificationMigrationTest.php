<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class IsirVerificationMigrationTest extends TestCase
{
    public function testFreshInstallationAddsOnlyDefinitionsAndSelfImplications(): void
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261128000010_AddSisIsirVerificationPermissions.php';
        $f = new \Tests\Support\IsirFixture();
        $s = $f->sis;
        foreach (['sis:isir:verify', 'sis:isir:report'] as $duty) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $s->sql->execute('DELETE FROM sis_access_user_permissions WHERE permission_id = ?', [$p['id']]);
            $s->sql->execute('DELETE FROM sis_access_implications WHERE ancestor_id = ?', [$p['id']]);
            $s->sql->execute('DELETE FROM sis_access_permissions WHERE id = ?', [$p['id']]);
        }
        $grants = $s->sql->rows('sis_access_user_permissions');
        $migration = new \AddSisIsirVerificationPermissions('20261128000010');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Infrastructure\Persistence\DatabaseMigrationAdapter($s->connection, 'migration')]));
        $migration->up();
        foreach (['sis:isir:verify', 'sis:isir:report'] as $duty) {
            $p = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            self::assertSame(1, (int) $p['is_system']);
            self::assertNotNull($s->sql->one('sis_access_implications', ['ancestor_id' => $p['id'],
                'descendant_id' => $p['id']]));
        }
        self::assertSame($grants, $s->sql->rows('sis_access_user_permissions'));
    }

    public function testRepeatedPermissionInstallationPreservesHistoryProjectionsAndGrants(): void
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261128000010_AddSisIsirVerificationPermissions.php';
        $f = new \Tests\Support\IsirFixture();
        $f->service->receive($f::source());
        $s = $f->sis;
        $tables = ['sis_history_events', 'sis_isir_applications', 'sis_access_permissions',
            'sis_access_implications', 'sis_access_user_permissions'];
        $before = [];
        foreach ($tables as $t) {
            $before[$t] = $s->sql->rows($t);
        }
        $migration = new \AddSisIsirVerificationPermissions('20261128000010');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Infrastructure\Persistence\DatabaseMigrationAdapter($s->connection, 'migration')]));
        $migration->up();
        $migration->up();
        foreach ($tables as $t) {
            self::assertSame($before[$t], $s->sql->rows($t));
        }
    }
}
