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
        $r = str_repeat(' ', 7944);
        foreach (
            [1 => '7', 2 => '11111111-2222-3333-4444-555555555555',
            38 => sprintf('aaaaaaaa-bbbb-cccc-dddd-%012d', $number), 74 => '99999999-8888-7777-6666-555555555555',
            110 => sprintf('%02d', $number), 133 => '20260809', 141 => 'Processed', 176 => '-01500',
            243 => 'Fictional', 293 => 'Applicant', 338 => '20050319', 346 => '999001234',
            875 => '012345',
            7086 => 'CUI//SP-TAX', 7097 => 'FICTIONAL-TAX-DO-NOT-RETAIN', 7895 => 'CUI//SP-TAX'] as $start => $value
        ) {
            $r = substr_replace($r, $value, $start - 1, strlen($value));
        }
        return $r;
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
        $rows = new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL.BATCH');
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
        self::assertSame($rows, new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL.BATCH'));
        self::assertFileExists($file);
    }
    public function testExcludedTaxOnlyChangesNeverEnterTheMinimizedSourceSnapshot(): void
    {
        $first = new FixedWidthIsirInbox($this->config)->extract($this->file(self::record()), 'FICTIONAL');
        $changed = substr_replace(self::record(), 'OTHER-TAX-VALUE', 7100, 15);
        $second = new FixedWidthIsirInbox($this->config)->extract($this->file($changed), 'FICTIONAL');
        self::assertSame($first, $second);
    }
    public function testUnsupportedAwardYearAndTruncatedRecordsFailClosed(): void
    {
        foreach ([substr(self::record(), 1), '8' . substr(self::record(), 1)] as $record) {
            try {
                new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL');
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
            new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL');
            self::fail('A source for another school was accepted.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $file = $this->file(self::record());
        chmod($file, 0644);
        clearstatcache(true, $file);
        $this->expectException(\RuntimeException::class);
        new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL');
    }
    public function testDisabledPolicyAndSymlinksAreRejected(): void
    {
        $file = $this->file(self::record());
        symlink($file, $this->directory . '/link.dat');
        try {
            new FixedWidthIsirInbox($this->config)->extract($this->directory . '/link.dat', 'FICTIONAL');
            self::fail('A symlink was accepted.');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        $this->config->setConfigKey('isir', ['enabled' => false]);
        $this->expectException(\RuntimeException::class);
        new FixedWidthIsirInbox($this->config)->extract($file, 'FICTIONAL');
    }
    public function testRejectSlotsAreParsedWithoutLosingSingleCharacterCodes(): void
    {
        $record = substr_replace(self::record(), 'A 1 1346', 3957, 8);
        $rows = new FixedWidthIsirInbox($this->config)->extract($this->file($record), 'FICTIONAL');
        self::assertSame(['A', '1', '13', '46'], $rows[0]['rejects']);
    }
}
