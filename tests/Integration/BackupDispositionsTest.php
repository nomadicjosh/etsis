<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\SqlBackupDispositions;
use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection\Pdo\Sqlite;

final class BackupDispositionsTest extends TestCase
{
    public function testLiveRemovalsAreReadByReferenceOnly(): void
    {
        $connection = new Sqlite(["driver" => "pdo_sqlite", "dsn" => "sqlite::memory:"]);
        $sql = new SqlRecords($connection->queryBuilder());
        $dispositions = new SqlBackupDispositions($sql);
        self::assertSame([], $dispositions->removedDocuments(10));
        self::assertSame([], $dispositions->advisingDisposedSince(0, 10));
        $sql->execute(
            "CREATE TABLE sis_admission_documents (id TEXT PRIMARY KEY, application_id TEXT, status TEXT, " .
                "protected_metadata TEXT)",
        );
        $sql->execute(
            "CREATE TABLE sis_advising_retention_decisions (id TEXT PRIMARY KEY, student_id TEXT, action TEXT, " .
                "decided_at INTEGER)",
        );
        $application = EntityId::generate()->value;
        $documents = [];
        foreach (["ready", "purging", "purged", "quarantined"] as $status) {
            $id = EntityId::generate()->value;
            $documents[$status] = $id;
            $sql->insert("sis_admission_documents", [
                "id" => $id,
                "application_id" => $application,
                "status" => $status,
                "protected_metadata" => "sealed-fictional-metadata",
            ]);
        }
        $before = EntityId::generate()->value;
        $after = EntityId::generate()->value;
        $kept = EntityId::generate()->value;
        $decisions = [
            [$before, "dispose", 100],
            [$after, "dispose", 500],
            [$after, "dispose", 600],
            [$kept, "keep", 700],
        ];
        foreach ($decisions as [$student, $action, $at]) {
            $sql->insert("sis_advising_retention_decisions", [
                "id" => EntityId::generate()->value,
                "student_id" => $student,
                "action" => $action,
                "decided_at" => $at,
            ]);
        }
        $removed = $dispositions->removedDocuments(10);
        self::assertEqualsCanonicalizing(
            [$documents["purging"], $documents["purged"]],
            array_column($removed, "document"),
        );
        self::assertSame([$application, $application], array_column($removed, "application"));
        self::assertStringNotContainsString("sealed", json_encode($removed));
        self::assertSame([$after], $dispositions->advisingDisposedSince(500, 10));
        $this->expectException(\RuntimeException::class);
        $dispositions->removedDocuments(1);
    }
}
