<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Reporting\SqlReportResultReader;
use PDOException;
use PHPUnit\Framework\TestCase;

/** A statement the server stops at its time limit becomes a report refusal; other storage errors stay errors. */
final class ReportStatementTimeLimitTest extends TestCase
{
    private static function error(string $state, int $code): PDOException
    {
        $error = new PDOException('fictional storage message');
        $error->errorInfo = [$state, $code, 'fictional driver message'];
        return $error;
    }

    public function testEachEnginesStatementTimeLimitIsRecognized(): void
    {
        self::assertTrue(SqlReportResultReader::cancelledByTimeLimit(self::error('57014', 7)));
        self::assertTrue(SqlReportResultReader::cancelledByTimeLimit(self::error('HY000', 3024)));
        self::assertTrue(SqlReportResultReader::cancelledByTimeLimit(self::error('70100', 1969)));
    }

    public function testOtherStorageErrorsAreNotMistakenForTheTimeLimit(): void
    {
        self::assertFalse(SqlReportResultReader::cancelledByTimeLimit(self::error('23505', 7)));
        self::assertFalse(SqlReportResultReader::cancelledByTimeLimit(self::error('40001', 1213)));
        self::assertFalse(SqlReportResultReader::cancelledByTimeLimit(self::error('HY000', 1205)));
        self::assertFalse(SqlReportResultReader::cancelledByTimeLimit(new PDOException('no driver details')));
    }
}
