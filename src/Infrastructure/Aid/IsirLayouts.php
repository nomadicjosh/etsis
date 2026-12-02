<?php

declare(strict_types=1);

namespace Infrastructure\Aid;

use Domain\Aid\ValueObject\AwardYear;

/** Trusted Volume 4A definitions, reviewed September 2026. Offsets are one-based byte positions.
 * These are published file formats, not user-configurable mappings or calendar-year guesses.
 */
final class IsirLayouts
{
    private const array DEFINITIONS = [
            2026 => [
                'indicator' => '7', 'processed' => [133, 8], 'processed_format' => 'date',
                'status' => [141, 30], 'sai' => [176, 6], 'schools_start' => 875,
                'c_flag' => [3954, 1], 'rejects' => [3958, 110],
                'pell' => ['eligible' => [3951, 1], 'maximum' => [191, 1], 'minimum' => [192, 1],
                    'iasg' => [2793, 1], 'cfh' => [2794, 1], 'version' => [193, 1]],
            ],
            2027 => [
                'indicator' => '8', 'processed' => [163, 23], 'processed_format' => 'central_timestamp',
                'status' => [186, 30], 'sai' => [221, 6], 'schools_start' => 895,
                'c_flag' => [3990, 1], 'rejects' => [3994, 110],
                'pell' => ['eligible' => [3987, 1], 'maximum' => [236, 1], 'minimum' => [237, 1],
                    'iasg' => [2793, 1], 'cfh' => [2794, 1], 'version' => [238, 3]],
            ],
    ];

    public static function years(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public static function forYear(AwardYear $year): array
    {
        $definition = self::DEFINITIONS[$year->startsIn] ??
        throw new \InvalidArgumentException('No reviewed ISIR layout is installed for this award year.');
        return $definition + [
            'year' => $year->startsIn,
            'length' => 7944,
            'application_uuid' => [2, 36], 'transaction_uuid' => [38, 36], 'person_uuid' => [74, 36],
            'number' => [110, 2], 'given_name' => [243, 35], 'family_name' => [293, 35],
            'birth_date' => [338, 8], 'verification' => [2810, 2],
        ];
    }
}
