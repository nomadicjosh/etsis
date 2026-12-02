<?php

declare(strict_types=1);

namespace Tests\Support;

/** Fictional fixed-width records; positions are independently transcribed from the two official layouts. */
final class FictionalIsirRecords
{
    public static function record(
        int $awardYear,
        int $number = 1,
        string $timestamp = '2026-08-09 14:34:56 CDT'
    ): string {
        $fields = [
            2 => '11111111-2222-3333-4444-555555555555',
            38 => sprintf('aaaaaaaa-bbbb-cccc-dddd-%012d', $number),
            74 => '99999999-8888-7777-6666-555555555555', 110 => sprintf('%02d', $number),
            243 => 'Fictional', 293 => 'Applicant', 338 => '20050319', 346 => '999001234',
            7086 => 'CUI//SP-TAX', 7097 => 'FICTIONAL-TAX-DO-NOT-RETAIN', 7895 => 'CUI//SP-TAX',
        ];
        $fields += match ($awardYear) {
            2026 => [1 => '7', 133 => '20260809', 141 => 'Processed', 176 => '-01500', 875 => '012345'],
            2027 => [1 => '8', 163 => $timestamp, 186 => 'Processed', 221 => '-01500', 895 => '012345',
                236 => '1', 238 => '1.0', 3987 => 'Y'],
            default => throw new \InvalidArgumentException('No fictional record layout for this year.'),
        };
        $record = str_repeat(' ', 7944);
        foreach ($fields as $start => $value) {
            $record = substr_replace($record, $value, $start - 1, strlen($value));
        }
        return $record;
    }
}
