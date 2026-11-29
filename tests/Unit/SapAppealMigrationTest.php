<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SapAppealMigrationTest extends TestCase
{
    public function testRepeatedPermissionSetupPreservesProtectedEventsHeadersPoliciesAndCurrentGrants(): void
    {
        require_once dirname(__DIR__) . '/Support/SapAppealFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261128000015_AddSisSapAppealAuthority.php';
        $f = new \Tests\Support\SapAppealFixture();
        $f->submit();
        $f->save($f->review(true));
        $s = $f->outcomes->sap->aid->g->sis;
        $tables = ['sis_history_events', 'sis_sap_outcomes', 'sis_sap_assessments', 'sis_access_permissions',
            'sis_access_implications', 'sis_access_user_permissions'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $s->sql->rows($table);
        }
        $m = new \AddSisSapAppealAuthority('20261128000015');
        $m->setObjectMap(new \ArrayObject(['phpmig.adapter' => new \Infrastructure\Persistence\DatabaseMigrationAdapter(
            $s->connection,
            'migration'
        )]));
        $m->up();
        $m->up();
        foreach ($tables as $table) {
            self::assertSame($before[$table], $s->sql->rows($table));
        }
        self::assertSame('plan_pending', $f->show()['summary']['outcome']);
    }
}
