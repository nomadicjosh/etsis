<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Qubus\Expressive\Schema\CreateTable;

final class TranscriptDesignMigrationTest extends TestCase
{
    public function testFiveDialectsAndPopulatedRepeatPreserveExistingFactsAndGrantNothing(): void
    {
        require_once dirname(__DIR__, 2) . "/database/migrations/20261129000003_CreateSisTranscriptDesigns.php";
        $stub = $this->createStub(Connection::class);
        $stub
            ->method("quoteIdentifier")
            ->willReturnCallback(
                static fn(string $s): string => '"' . $s . '"',
            );
        foreach (["MySQL", "PostgreSQL", "SQLite", "SQLServer", "Oracle"] as $dialect) {
            $table = new CreateTable("sis_transcript_designs");
            \CreateSisTranscriptDesigns::definition($table);
            $compiler = "Qubus\\Expressive\\Schema\\Compiler\\" . $dialect;
            $sql = json_encode(
                new $compiler($stub)->create($table),
                JSON_THROW_ON_ERROR,
            );
            self::assertStringContainsString("CREATE TABLE", $sql);
            self::assertDoesNotMatchRegularExpression(
                "/DROP |DELETE FROM|UPDATE |COLLATE|AUTO_INCREMENT/i",
                $sql,
            );
            self::assertStringNotContainsString("sis_history_events", $sql);
        }
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        $f = new \SisFixture();
        $tables = array_column(
            $f->sql->fetch(
                "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name",
            ),
            "name",
        );
        $before = array_map($f->sql->rows(...), $tables);
        $m = new \CreateSisTranscriptDesigns("20261129000003");
        $m->setObjectMap(
            new \ArrayObject([
                "phpmig.adapter" => new DbalMigrationAdapter(
                    $f->connection,
                    "test_migrations",
                ),
            ]),
        );
        $m->up();
        self::assertSame($before, array_map($f->sql->rows(...), $tables));
        self::assertSame([], $f->sql->rows("sis_transcript_designs"));
        self::assertSame(
            1,
            count(
                $f->sql->rows("sis_access_permissions", [
                    "name" => "sis:transcript:layouts",
                ]),
            ),
        );
    }
}
