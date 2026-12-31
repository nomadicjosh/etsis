<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Persistence\SqlRecords;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection\Pdo\Sqlite;

/** The request-path table check is a targeted lookup that still sees tables created or dropped mid-process. */
final class SqlRecordsTableExistsTest extends TestCase
{
    public function testItFindsOneTableWithoutListingAndSeesLaterSchemaChanges(): void
    {
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite::memory:']);
        $sql = new SqlRecords($connection->queryBuilder());
        $connection->pdo->exec('CREATE TABLE sis_fictional_present (id INTEGER PRIMARY KEY)');
        $connection->pdo->exec('CREATE VIEW sis_fictional_view AS SELECT id FROM sis_fictional_present');

        self::assertTrue($sql->tableExists('sis_fictional_present'));
        self::assertTrue($sql->tableExists('SIS_Fictional_Present'), 'Names match case-insensitively.');
        self::assertFalse($sql->tableExists('sis_fictional_view'), 'Only base tables count, as before.');
        self::assertFalse($sql->tableExists('sis_fictional_absent'));

        // Never cached: a table created or dropped later in the same process is seen at once.
        $connection->pdo->exec('CREATE TABLE sis_fictional_absent (id INTEGER PRIMARY KEY)');
        self::assertTrue($sql->tableExists('sis_fictional_absent'));
        $connection->pdo->exec('DROP TABLE sis_fictional_present');
        self::assertFalse($sql->tableExists('sis_fictional_present'));
    }
}
