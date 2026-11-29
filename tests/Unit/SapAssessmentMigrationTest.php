<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class SapAssessmentMigrationTest extends TestCase
{
    public function testFivePortableCompilersAndRepeatedSetupPreservePopulatedFactsAndGrants(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261128000013_CreateSisSapAssessments.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $db = $this->createStub(Connection::class);
            $db->method('quoteIdentifier')->willReturnCallback(static fn(string $v): string => '"' . $v . '"');
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $table = new CreateTable('sis_sap_assessments');
            \CreateSisSapAssessments::assessments($table);
            $sql = json_encode(new $compiler($db)->create($table), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('source_hash', $sql);
            self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|AUTO_INCREMENT/i', $sql);
        }
        require_once dirname(__DIR__) . '/Support/SapAssessmentFixture.php';
        $f = new \Tests\Support\SapAssessmentFixture();
        $f->save(null, 0, $f->aid->student, $f->assessment());
        $s = $f->aid->g->sis;
        $tables = ['sis_history_events', 'sis_sap_assessments', 'sis_student_accounts',
            'sis_access_permissions', 'sis_access_implications', 'sis_access_user_permissions'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $s->sql->rows($table);
        }
        $m = new \CreateSisSapAssessments('20261128000013');
        $m->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Infrastructure\Persistence\DatabaseMigrationAdapter($s->connection, 'migration')]));
        $m->up();
        $m->up();
        foreach ($tables as $table) {
            self::assertSame($before[$table], $s->sql->rows($table));
        }
    }
}
