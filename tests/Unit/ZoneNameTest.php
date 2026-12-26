<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Shared\ValueObject\ZoneName;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class ZoneNameTest extends TestCase
{
    private function at(string $zone, string $utc = '2026-08-10T17:00:00Z'): DateTimeImmutable
    {
        return new DateTimeImmutable($utc)->setTimezone(new DateTimeZone($zone));
    }

    #[RequiresPhpExtension('intl')]
    public function testZonesAreNamedInFullAndFollowDaylightSaving(): void
    {
        self::assertSame('Pacific Daylight Time', ZoneName::of($this->at('America/Los_Angeles')));
        self::assertSame(
            'Pacific Standard Time',
            ZoneName::of($this->at('America/Los_Angeles', '2026-12-10T17:00:00Z')),
        );
        self::assertSame('Central Daylight Time', ZoneName::of($this->at('America/Chicago')));
        self::assertSame('Japan Standard Time', ZoneName::of($this->at('Asia/Tokyo')));
        self::assertSame('Coordinated Universal Time', ZoneName::of($this->at('UTC')));
        self::assertSame('GMT-07:00', ZoneName::of($this->at('-07:00')));
    }

    #[RequiresPhpExtension('intl')]
    public function testAnInstantReadsWithItsDateTimeAndFullZoneName(): void
    {
        self::assertSame(
            'Aug 10, 2026 at 10:00 am Pacific Daylight Time',
            ZoneName::at($this->at('America/Los_Angeles')),
        );
        self::assertSame('Aug 11, 2026 at 2:00 am Japan Standard Time', ZoneName::at($this->at('Asia/Tokyo')));
    }
}
