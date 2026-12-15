<?php

declare(strict_types=1);

namespace Tests\Unit;

use ArrayObject;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;

final class GradebookEnrollmentScopeTest extends TestCase
{
    public function testUnassignedEarlierMarksSurviveUpgradeAndRetryWithoutAnInferredEnrollment(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261214000001_AddSisGradebookEnrollmentScope.php';
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $pdo = $connection->pdo;
        $pdo->exec('CREATE TABLE sis_scores (id TEXT PRIMARY KEY, assignment_id TEXT, student_id TEXT, '
            . 'earned_hundredths INTEGER, version INTEGER, excused INTEGER, UNIQUE (assignment_id, student_id))');
        $pdo->exec('CREATE TABLE sis_attendance (id TEXT PRIMARY KEY, section_id TEXT, student_id TEXT, '
            . 'held_on TEXT, status TEXT, version INTEGER, UNIQUE (section_id, student_id, held_on))');
        $student = EntityId::generate()->value;
        $pdo->prepare('INSERT INTO sis_scores VALUES (?, ?, ?, 0, 3, 1)')->execute([
            EntityId::generate()->value, EntityId::generate()->value, $student,
        ]);
        $pdo->prepare('INSERT INTO sis_attendance VALUES (?, ?, ?, ?, ?, 2)')->execute([
            EntityId::generate()->value, EntityId::generate()->value, $student, '2026-08-11', 'late',
        ]);
        $tables = ['sis_scores', 'sis_attendance'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $pdo->query("SELECT * FROM $table")->fetchAll();
        }
        $migration = new \AddSisGradebookEnrollmentScope('20261214000001');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($connection, 'migration'),
        ]));
        // Resume after a first rename on engines where schema statements commit independently.
        $pdo->exec('ALTER TABLE sis_scores RENAME TO sis_scores_unassigned');
        $migration->up();
        $migration->up();
        foreach ($tables as $table) {
            self::assertSame($before[$table], $pdo->query("SELECT * FROM {$table}_unassigned")->fetchAll());
            self::assertSame([], $pdo->query("SELECT * FROM $table")->fetchAll());
            self::assertContains('enrollment_id', $connection->getSchema()->getColumns($table, clear: true));
        }
    }
}
