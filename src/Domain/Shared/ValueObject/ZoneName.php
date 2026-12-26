<?php

declare(strict_types=1);

namespace Domain\Shared\ValueObject;

use DateTimeImmutable;
use IntlDateFormatter;
use Throwable;

/**
 * The full name of the time zone in effect at an instant, such as "Pacific Daylight Time". Abbreviations such as
 * "CST" mean different zones in different countries, so person-facing times name their zone in full. The name is
 * English to match the English date wording around it. Without the intl extension, the zone identifier is used
 * ("America/Los_Angeles"), or "UTC-07:00" for a bare offset.
 */
final class ZoneName
{
    public static function of(DateTimeImmutable $at): string
    {
        $zone = $at->getTimezone();
        if (class_exists(IntlDateFormatter::class)) {
            try {
                $name = new IntlDateFormatter(
                    'en',
                    IntlDateFormatter::NONE,
                    IntlDateFormatter::NONE,
                    $zone,
                    IntlDateFormatter::GREGORIAN,
                    'zzzz',
                )->format($at);
                if (is_string($name) && $name !== '') {
                    return $name;
                }
            } catch (Throwable) {
                // Fall through to the identifier.
            }
        }
        $identifier = $zone->getName();
        return preg_match('/^[+-]\d{2}:\d{2}$/D', $identifier) === 1 ? 'UTC' . $identifier : $identifier;
    }

    /** The instant as "Aug 10, 2026 at 10:00 am Pacific Daylight Time", in the instant's own zone. */
    public static function at(DateTimeImmutable $at): string
    {
        return $at->format('M j, Y \a\t g:i a') . ' ' . self::of($at);
    }
}
