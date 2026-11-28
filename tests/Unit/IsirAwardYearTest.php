<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\AwardYear;
use Domain\Aid\ValueObject\IsirSchema;
use Infrastructure\Aid\IsirLayouts;
use PHPUnit\Framework\TestCase;

final class IsirAwardYearTest extends TestCase
{
    public function testHistoricalYearsRemainIndependentOfTheInstalledRawFileParsers(): void
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $source = \Tests\Support\IsirFixture::source();
        $source['year'] = 2038;
        IsirSchema::source($source);
        self::assertSame('2038–39', new AwardYear(2038)->label());
        $this->expectException(\InvalidArgumentException::class);
        IsirLayouts::forYear(new AwardYear(2038));
    }

    public function testYearAndTimestampValidationDoesNotAcceptMalformedHistoricalFacts(): void
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        foreach ([1899, 9999, '2027', 2027.0, true] as $year) {
            $source = \Tests\Support\IsirFixture::source();
            $source['year'] = $year;
            try {
                IsirSchema::source($source);
                self::fail('A malformed award-year identity was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        foreach (
            ['2026-08-10T14:34:56-05:00', '2026-08-09T25:34:56-05:00',
            '2026-08-09T14:34:56+24:00', '', null] as $timestamp
        ) {
            $source = \Tests\Support\IsirFixture::source();
            $source['processed_at'] = $timestamp;
            try {
                IsirSchema::source($source);
                self::fail('A malformed or inconsistent processing timestamp was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
