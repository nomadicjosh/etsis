<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\DatabaseMigrationAdapter;
use PDO;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection\PdoConnection;
use Qubus\Expressive\Connection\Pdo\Sqlite;
use Tests\Support\NativeQualificationDatabase;

final class GradebookEnrollmentUpgradeTest extends TestCase
{
    public function testNamedKeysAndRecordedMarksSurviveUpgrade(): void
    {
        $this->upgrade(new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']));
    }

    public function testIsolatedNativeUpgradeWithOriginalNamedPrimaryKeys(): void
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') !== '1') {
            self::markTestSkipped('Opt in to the disposable native qualification database.');
        }
        require_once dirname(__DIR__) . '/Support/NativeQualificationDatabase.php';
        $directory = sys_get_temp_dir() . '/etsis-gradebook-' . bin2hex(random_bytes(16));
        self::assertTrue(mkdir($directory, 0700));
        $database = new NativeQualificationDatabase($directory);
        try {
            $this->upgrade($database->connection());
        } finally {
            $database->close();
        }
    }

    private function upgrade(PdoConnection $connection): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261214000001_AddSisGradebookEnrollmentScope.php';
        $pdo = $connection->pdo;
        $student = EntityId::generate()->value;
        $task = EntityId::generate()->value;
        $section = EntityId::generate()->value;
        foreach (['sis_students' => $student, 'sis_assignments' => $task, 'sis_sections' => $section] as $table => $id) {
            $pdo->exec("CREATE TABLE $table (id VARCHAR(26) PRIMARY KEY)");
            $pdo->prepare("INSERT INTO $table (id) VALUES (?)")->execute([$id]);
        }
        $pdo->exec('CREATE TABLE sis_scores (id VARCHAR(26) NOT NULL, assignment_id VARCHAR(26) NOT NULL, '
            . 'student_id VARCHAR(26) NOT NULL, earned_hundredths INTEGER, version INTEGER, excused INTEGER, '
            . 'CONSTRAINT sis_scores_pk_id PRIMARY KEY (id), CONSTRAINT sis_w10_u0 UNIQUE (assignment_id, student_id))');
        $pdo->exec('CREATE TABLE sis_attendance (id VARCHAR(26) NOT NULL, section_id VARCHAR(26) NOT NULL, '
            . 'student_id VARCHAR(26) NOT NULL, held_on VARCHAR(10), status VARCHAR(12), version INTEGER, '
            . 'CONSTRAINT sis_attendance_pk_id PRIMARY KEY (id), '
            . 'CONSTRAINT sis_w11_u0 UNIQUE (section_id, student_id, held_on))');
        $pdo->prepare('INSERT INTO sis_scores VALUES (?, ?, ?, 0, 3, 1)')->execute([
            EntityId::generate()->value, $task, $student,
        ]);
        $pdo->prepare('INSERT INTO sis_attendance VALUES (?, ?, ?, ?, ?, 2)')->execute([
            EntityId::generate()->value, $section, $student, '2026-08-11', 'late',
        ]);
        $migration = new \AddSisGradebookEnrollmentScope('20261214000001');
        $migration->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DatabaseMigrationAdapter($connection, 'migration'),
        ]));
        $read = static fn(string $table): array => $pdo->query("SELECT * FROM $table ORDER BY id")
            ->fetchAll(PDO::FETCH_ASSOC);
        $before = ['sis_scores' => $read('sis_scores'), 'sis_attendance' => $read('sis_attendance')];
        $migration->up();
        foreach ($before as $name => $rows) {
            self::assertSame($rows, $read($name . '_unassigned'));
            self::assertSame([], $read($name));
        }
        foreach ([EntityId::generate(), EntityId::generate()] as $attempt) {
            $pdo->prepare('INSERT INTO sis_scores (id, assignment_id, student_id, enrollment_id, '
                . 'earned_hundredths, version, excused) VALUES (?, ?, ?, ?, 1234, 1, 0)')
                ->execute([EntityId::generate()->value, $task, $student, $attempt->value]);
            $pdo->prepare('INSERT INTO sis_attendance (id, section_id, student_id, enrollment_id, '
                . 'held_on, status, version) VALUES (?, ?, ?, ?, ?, ?, 1)')
                ->execute([EntityId::generate()->value, $section, $student, $attempt->value, '2026-08-11', 'present']);
        }
        $current = ['sis_scores' => $read('sis_scores'), 'sis_attendance' => $read('sis_attendance')];
        $migration->up();
        foreach ($before as $name => $rows) {
            self::assertSame($rows, $read($name . '_unassigned'));
            self::assertCount(2, $current[$name]);
            self::assertSame($current[$name], $read($name));
        }
    }
}
