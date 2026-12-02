<?php

declare(strict_types=1);

namespace Tests\Unit;

use Infrastructure\Aid\FixedWidthIsirInbox;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;

final class IsirInboxTest extends TestCase
{
    private string $directory;
    private Collection $config;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/FictionalIsirRecords.php';
        $this->directory = sys_get_temp_dir() . '/etsis-fictional-isir-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->config = Collection::factory([]);
        $this->config->setConfigKey(
            'isir',
            ['enabled' => true, 'school_code' => '012345', 'inbox' => $this->directory],
        );
        $this->config->setConfigKey('app', ['crypto_key' => 'fictional-private-test-key-only']);
    }
    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }
    public static function record(int $number = 1): string
    {
        return \Tests\Support\FictionalIsirRecords::record(2026, $number);
    }
    private function file(string $value): string
    {
        $file = $this->directory . '/source.dat';
        file_put_contents($file, $value);
        chmod($file, 0600);
        return $file;
    }
    public function testCurrentOfficialRecordOffsetsProduceOnlyAllowlistedNonTaxFields(): void
    {
        $file = $this->file(self::record() . "\r\n" . self::record(2) . "\n");
        $rows = new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL.BATCH', 2026);
        self::assertCount(2, $rows);
        self::assertSame(-1500, $rows[0]['sai']);
        self::assertSame('2005-03-19', $rows[0]['birth_date']);
        self::assertSame('Fictional', $rows[0]['given_name']);
        self::assertSame(2, $rows[1]['number']);
        $json = json_encode($rows, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('999001234', $json);
        self::assertStringNotContainsString('FICTIONAL-TAX', $json);
        self::assertStringNotContainsString('CUI', $json);
        self::assertStringNotContainsString($file, $json);
        self::assertStringNotContainsString(self::record(), $json);
        self::assertSame($rows, new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL.BATCH', 2026));
        self::assertFileExists($file);
    }

    public function testPellIndicatorsUsePublished2026PositionsWithoutCopyingTaxInformation(): void
    {
        $record = self::record();
        foreach ([191 => '2', 192 => '5', 193 => '1', 2793 => '3', 2794 => '1', 3951 => 'Y'] as $position => $value) {
            $record = substr_replace($record, $value, $position - 1, 1);
        }
        $rows = new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL.PELL', 2026);
        self::assertSame(['eligible' => 'Y', 'maximum' => '2', 'minimum' => '5',
            'iasg' => '3', 'cfh' => '1', 'version' => '1'], $rows[0]['pell']);
        self::assertStringNotContainsString('FICTIONAL-TAX', json_encode($rows, JSON_THROW_ON_ERROR));
        $record = substr_replace($record, 'N', 3950, 1);
        $this->expectException(\InvalidArgumentException::class);
        new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL.BAD', 2026);
    }
    public function testExcludedTaxOnlyChangesNeverEnterTheMinimizedSourceSnapshot(): void
    {
        $first = new FixedWidthIsirInbox($this->config)->extract($this->file(self::record()), 'FICTIONAL', 2026);
        $changed = substr_replace(self::record(), 'OTHER-TAX-VALUE', 7100, 15);
        $second = new FixedWidthIsirInbox($this->config)->extract($this->file($changed), 'FICTIONAL', 2026);
        self::assertSame($first, $second);
    }
    public function testUnsupportedAwardYearAndTruncatedRecordsFailClosed(): void
    {
        foreach ([substr(self::record(), 1), '8' . substr(self::record(), 1)] as $record) {
            try {
                new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL', 2026);
                self::fail('An unsupported ISIR was accepted.');
            } catch (\RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
    public function testWrongInstitutionAndWorldReadableSourceAreRejected(): void
    {
        $file = $this->file(substr_replace(self::record(), '099999', 874, 6));
        try {
            new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL', 2026);
            self::fail('A source for another school was accepted.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $file = $this->file(self::record());
        chmod($file, 0644);
        clearstatcache(true, $file);
        $this->expectException(\RuntimeException::class);
        new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL', 2026);
    }
    public function testDisabledPolicyAndSymlinksAreRejected(): void
    {
        $file = $this->file(self::record());
        symlink($file, $this->directory . '/link.dat');
        try {
            new FixedWidthIsirInbox($this->config)->extract($this->directory . '/link.dat', 'FICTIONAL', 2026);
            self::fail('A symlink was accepted.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $this->config->setConfigKey('isir', ['enabled' => false]);
        $this->expectException(\RuntimeException::class);
        new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL', 2026);
    }
    public function testRejectSlotsAreParsedWithoutLosingSingleCharacterCodes(): void
    {
        $record = substr_replace(self::record(), 'A 1 1346', 3957, 8);
        $rows = new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL', 2026);
        self::assertSame(['A', '1', '13', '46'], $rows[0]['rejects']);
    }

    public function test2027LayoutUsesItsPublishedOffsetsAndRetainsTheSuppliedTimestamp(): void
    {
        $record = \Tests\Support\FictionalIsirRecords::record(2027);
        $record = substr_replace($record, 'Y', 3989, 1);
        $record = substr_replace($record, 'A 1 1346', 3993, 8);
        $record = substr_replace($record, 'V4', 2809, 2);
        foreach ([3987 => 'Y', 236 => '2', 237 => '5', 238 => '1.0', 2793 => '3', 2794 => '1'] as $start => $text) {
            $record = substr_replace($record, $text, $start - 1, strlen($text));
        }
        $s = new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL.2027', 2027)[0];
        self::assertSame(2027, $s['year']);
        self::assertSame(-1500, $s['sai']);
        self::assertSame('Processed', $s['status']);
        self::assertSame('2026-08-09', $s['processed_on']);
        self::assertSame('2026-08-09T14:34:56-05:00', $s['processed_at']);
        self::assertTrue($s['c_flag']);
        self::assertSame(['A', '1', '13', '46'], $s['rejects']);
        self::assertSame('V4', $s['verification']);
        self::assertSame('Fictional', $s['given_name']);
        self::assertSame('012345', $s['school_code']);
        self::assertSame(['eligible' => 'Y', 'maximum' => '2', 'minimum' => '5',
            'iasg' => '3', 'cfh' => '1', 'version' => '1.0'], $s['pell']);
        $json = json_encode($s, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('999001234', $json);
        self::assertStringNotContainsString('FICTIONAL-TAX', $json);
        self::assertStringNotContainsString('CUI', $json);
        $old = new FixedWidthIsirInbox($this->config)->extract($this->file(self::record()), 'FICTIONAL.2026', 2026)[0];
        self::assertArrayNotHasKey('processed_at', $old);
    }

    public function testSelectedAwardYearCannotBeGuessedFromTheCalendarOrARepeatedIndicator(): void
    {
        foreach ([2028, 2036] as $year) {
            try {
                new FixedWidthIsirInbox($this->config)->extract($this->file(self::record()), 'FICTIONAL', $year);
                self::fail('An unreviewed future-year layout was inferred.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        foreach ([[2026, 2027], [2027, 2026]] as [$sourceYear, $selectedYear]) {
            try {
                $raw = \Tests\Support\FictionalIsirRecords::record($sourceYear);
                new FixedWidthIsirInbox($this->config)->extract($this->file($raw), 'FICTIONAL', $selectedYear);
                self::fail('A source from a different award year was accepted.');
            } catch (\RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testTheThreeByte2027VersionIsRetainedWithoutInventingAnAwardCalculation(): void
    {
        $record = \Tests\Support\FictionalIsirRecords::record(2027);
        $s = new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL.VERSION', 2027)[0];
        self::assertSame('1.0', $s['pell']['version']);
        self::assertSame('Y', $s['pell']['eligible']);
        $this->expectException(\InvalidArgumentException::class);
        \Domain\Aid\ValueObject\PellScheduledAward::catalog(2027);
    }

    public function testPellVersionFormatsCannotBeCopiedAcrossAwardYears(): void
    {
        foreach (
            [[2027, ''], [2027, '1'], [2027, '10'], [2027, 'x.y'], [2027, '1.1'],
            [2027, '2.0'], [2026, '1.0']] as [$year, $version]
        ) {
            try {
                \Domain\Aid\ValueObject\IsirSchema::pell(['eligible' => 'Y', 'maximum' => '1', 'minimum' => '',
                    'iasg' => '', 'cfh' => '', 'version' => $version], $year);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
                continue;
            }
            self::fail('An ISIR version was silently converted across award years.');
        }
    }

    public function testAnUnreviewed2027VersionCannotBeParsedUsingTheOldOffsets(): void
    {
        foreach (['', '1.1', '2.0'] as $version) {
            $raw = substr_replace(\Tests\Support\FictionalIsirRecords::record(2027), str_pad($version, 3), 237, 3);
            try {
                new FixedWidthIsirInbox($this->config)->extract($this->file($raw), 'FICTIONAL.UNKNOWN.VERSION', 2027);
            } catch (\InvalidArgumentException $e) {
                self::assertStringNotContainsString('FICTIONAL-TAX', $e->getMessage());
                self::assertStringNotContainsString('999001234', $e->getMessage());
                continue;
            }
            self::fail('An unreviewed record version was read through known-year offsets.');
        }
    }

    public function testRejectedNewYearIndicatorsDoNotExposeSourceDataWhenExceptionArgumentsAreCaptured(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $raw = substr_replace(\Tests\Support\FictionalIsirRecords::record(2027), '2.0', 237, 3);
            try {
                new FixedWidthIsirInbox($this->config)->extract($this->file($raw), 'FICTIONAL.PRIVATE.REFERENCE', 2027);
            } catch (\InvalidArgumentException $e) {
                $trace = $e->__toString();
                foreach (
                    ['FICTIONAL-TAX', '999001234', 'Fictional', 'Applicant', 'FICTIONAL.PRIVATE.REFERENCE'] as $secret
                ) {
                    self::assertStringNotContainsString($secret, $trace);
                }
                self::assertStringContainsString('SensitiveParameterValue', $trace);
                return;
            }
            self::fail('The unreviewed source version was accepted.');
        } finally {
            ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
        }
    }

    public function testMixedYearFilesAndInvalidCentralTimestampsFailClosed(): void
    {
        $reader = new FixedWidthIsirInbox($this->config);
        try {
            $raw = self::record() . "\n" . \Tests\Support\FictionalIsirRecords::record(2027);
            $reader->extract($this->file($raw), 'FICTIONAL', 2026);
            self::fail('Mixed-year source returned a partial extraction.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        foreach (
            ['2026-08-09 14:34:56 CST', '2026-03-08 02:30:00 CST', '2026-02-30 12:00:00 CST',
            '2026-08-09 14:34:56 UTC'] as $timestamp
        ) {
            try {
                $raw = \Tests\Support\FictionalIsirRecords::record(2027, timestamp: $timestamp);
                $reader->extract($this->file($raw), 'FICTIONAL', 2027);
                self::fail('Invalid processing timestamp accepted.');
            } catch (\RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testFallOverlapPreservesTwoDistinctCentralTimeInstants(): void
    {
        foreach (['CDT' => '-05:00', 'CST' => '-06:00'] as $zone => $offset) {
            $raw = \Tests\Support\FictionalIsirRecords::record(2027, timestamp: '2026-11-01 01:30:00 ' . $zone);
            $s = new FixedWidthIsirInbox($this->config)->extract($this->file($raw), 'FICTIONAL', 2027)[0];
            self::assertSame('2026-11-01T01:30:00' . $offset, $s['processed_at']);
        }
    }
}
