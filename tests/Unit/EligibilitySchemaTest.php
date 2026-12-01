<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class EligibilitySchemaTest extends TestCase
{
    public function testReviewRoutingCompilesForEverySupportedDialectWithoutPayloadIndexes(): void
    {
        require_once dirname(__DIR__, 2) . '/database/migrations/20261130000003_CreateSisAidEligibilityReviews.php';
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $driver) {
            $connection = $this->createStub(Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(
                static fn(string $name): string => match ($driver) {
                    'MySQL' => '`' . $name . '`',
                    'SQLServer' => '[' . $name . ']',
                    default => '"' . $name . '"',
                }
            );
            $class = 'Qubus\\Expressive\\Schema\\Compiler\\' . $driver;
            $table = new CreateTable('sis_aid_eligibility');
            \CreateSisAidEligibilityReviews::reviews($table);
            $sql = json_encode((new $class($connection))->create($table), JSON_THROW_ON_ERROR);
            self::assertStringContainsString('fae_pursuit_year_term', $sql, $driver);
            self::assertStringContainsString('fae_student_page', $sql, $driver);
            self::assertStringNotContainsString('JSONB', $sql, $driver);
            self::assertStringNotContainsString('COLLATE', $sql, $driver);
        }
    }
}
