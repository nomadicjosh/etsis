<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class GraduationReportMigrationTest extends TestCase
{
    public static function dialects(): iterable
    {
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            yield $dialect => [$dialect];
        }
    }

    #[DataProvider('dialects')]
    public function testCuratedGraduationProjectionCompilesWithoutBusinessConversion(string $dialect): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261203000000_CreateSisGraduationReportIndex.php';
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn(string $id): string => '"' . $id . '"');
        $table = new CreateTable('sis_graduation_report_index');
        \CreateSisGraduationReportIndex::define($table);
        $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
        $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
        foreach (
            ['PRIMARY KEY', 'student_id', 'status', 'credential_id', 'awarded_on', 'sealed_state',
            'source_hash', 'head_hash', 'sgri_student_page'] as $expected
        ) {
            self::assertStringContainsString($expected, $sql);
        }
        self::assertDoesNotMatchRegularExpression('/AUTO_INCREMENT|IDENTITY|DROP |DELETE FROM/i', $sql);
        foreach (['reason', 'snapshot', 'attested', 'history_acknowledged', 'tax', 'password'] as $private) {
            self::assertStringNotContainsString($private, $sql);
        }
    }
}
