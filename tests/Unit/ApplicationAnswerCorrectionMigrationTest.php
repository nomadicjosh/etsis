<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Schema\CreateTable;

final class ApplicationAnswerCorrectionMigrationTest extends TestCase
{
    public function testSealedAnswerCorrectionsCompileAcrossFiveDialectsAndRefuseRollback(): void
    {
        $file = dirname(__DIR__, 2) . '/database/migrations/20261229000002_CreateSisApplicationAnswerCorrections.php';
        require_once $file;
        $table = new CreateTable('sis_application_answer_corrections');
        \CreateSisApplicationAnswerCorrections::define($table);
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $id): string => '"' . $id . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
            foreach (['CREATE TABLE', 'saac_app_page', 'saac_open_field', 'sealed_data', 'sis_applications'] as $part) {
                self::assertStringContainsString($part, $sql);
            }
            self::assertDoesNotMatchRegularExpression('/INSERT INTO|UPDATE |DELETE FROM|AUTO_INCREMENT/i', $sql);
            foreach (['proposed', 'reason', 'answers', 'sis_history_events'] as $private) {
                self::assertStringNotContainsString($private, $sql);
            }
        }
        self::assertStringContainsString('throw new LogicException', (string) file_get_contents($file));
    }

    public function testSealedDecisionReviewsCompileAcrossFiveDialectsAndRefuseRollback(): void
    {
        $file = dirname(__DIR__, 2) . '/database/migrations/20261229000003_CreateSisApplicationDecisionReviews.php';
        require_once $file;
        $table = new CreateTable('sis_application_decision_reviews');
        \CreateSisApplicationDecisionReviews::define($table);
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $id): string => '"' . $id . '"');
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            $sql = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
            foreach (['CREATE TABLE', 'sadr_app_status', 'sadr_app_decision', 'sealed_data', 'sis_applications'] as $part) {
                self::assertStringContainsString($part, $sql);
            }
            self::assertDoesNotMatchRegularExpression('/INSERT INTO|UPDATE |DELETE FROM|AUTO_INCREMENT/i', $sql);
            foreach (['reason', 'answers', 'corrected', 'sis_history_events'] as $private) {
                self::assertStringNotContainsString($private, $sql);
            }
        }
        self::assertStringContainsString('throw new LogicException', (string) file_get_contents($file));
    }
}
