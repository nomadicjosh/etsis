<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Fictional, deliberately messy exports in the shape older student systems (eduTrac person, stal and sacp tables)
 * produce. Every name and address is invented; emails use the reserved example.test domain.
 */
final class MessyLegacyExport
{
    public const string BOM = "\xEF\xBB\xBF";

    /** Student export rows: [label, stuID, fname, lname, email, acadProgCode, startTerm, endTerm, currStatus]. */
    public static function studentRows(): array
    {
        return [
            ['clean active, trailing spaces, lower-case codes', 'L-1001 ', 'Avery ', ' Quill', 'Avery.Quill@Example.test ',
                'bscs', '2026fa ', '', 'A'],
            ['withdrawn with end term', 'L-1002', 'Blair', 'Okafor', 'blair.okafor@example.test', 'BSCS', '2026FA',
                '2026FA', 'W'],
            ['graduated, mixed-case codes and status word', 'L-1003', 'Casey', 'Lindqvist',
                'casey.lindqvist@example.test', 'BsCs', '2026Fa', '2026fa', 'Graduated'],
            ['duplicate source ID differing only by case (1)', 'l-1004', 'Devon', 'Achebe', 'devon.achebe@example.test',
                'BSCS', '2026FA', '', 'A'],
            ['duplicate source ID differing only by case (2)', 'L-1004', 'Devon', 'Achebe',
                'devon.achebe2@example.test', 'BSCS', '2026FA', '', 'A'],
            ['blank required email', 'L-1005', 'Emery', 'Novak', '', 'BSCS', '2026FA', '', 'A'],
            ['unknown program code', 'L-1006', 'Finley', 'Haddad', 'finley.haddad@example.test', 'NOPE', '2026FA', '',
                'A'],
            ['unknown term code', 'L-1007', 'Gray', 'Moreau', 'gray.moreau@example.test', 'BSCS', '1999XX', '', 'A'],
            ['invalid date where a term belongs', 'L-1008', 'Harper', 'Silva', 'harper.silva@example.test', 'BSCS',
                '2026-13-45', '', 'A'],
            ['person who already exists', 'L-1009', 'Existing', 'Person', 'existing.person@example.test', 'BSCS',
                '2026FA', '', 'A'],
            ['one person with two programs (1)', 'L-1010', 'Indigo', 'Park', 'indigo.park@example.test', 'BSCS',
                '2026FA', '', 'A'],
            ['one person with two programs (2)', 'L-1011', 'Indigo', 'Park', 'INDIGO.PARK@example.test', 'BSCS',
                '2026FA', '', 'A'],
            ['very long name', 'L-1012', str_repeat('Jordanna', 30), 'Reyes', 'jordanna.reyes@example.test', 'BSCS',
                '2026FA', '', 'A'],
            ['spreadsheet formula', 'L-1013', "=cmd|' /C calc'!A0", 'Tanaka', 'kai.tanaka@example.test', 'BSCS',
                '2026FA', '', 'A'],
            ['inactive', 'L-1014', 'Logan', 'Mbeki', 'logan.mbeki@example.test', 'BSCS', '2026FA', '', 'I'],
            ['unknown status', 'L-1015', 'Morgan', 'Ivanova', 'morgan.ivanova@example.test', 'BSCS', '2026FA', '',
                'Suspended'],
            ['active with end term', 'L-1016', 'Noor', 'Castillo', 'noor.castillo@example.test', 'BSCS', '2026FA',
                '2026FA', 'A'],
        ];
    }

    public const array STUDENT_HEADERS = ['stuID', 'fname', 'lname', 'email', 'acadProgCode', 'startTerm', 'endTerm',
        'currStatus'];

    /** The mapping a reviewer chooses for the student export. */
    public const array STUDENT_MAPPING = ['external_id' => 0, 'given_name' => 1, 'family_name' => 2, 'email' => 3,
        'program_code' => 4, 'start_term_code' => 5, 'end_term_code' => 6, 'status' => 7];

    /** @param list<string>|null $labels only these rows, by label */
    public static function students(string $delimiter = ',', bool $bom = true, ?array $labels = null): string
    {
        $rows = array_values(array_filter(
            self::studentRows(),
            static fn(array $row): bool => $labels === null || in_array($row[0], $labels, true),
        ));
        return ($bom ? self::BOM : '') . self::csv(self::STUDENT_HEADERS, array_map(
            static fn(array $row): array => array_slice($row, 1),
            $rows,
        ), $delimiter);
    }

    /** Exported by an older spreadsheet as Windows-1252: curly quotes are single bytes that are not UTF-8. */
    public static function windows1252Students(): string
    {
        return "stuID,fname,lname,email,acadProgCode,startTerm,endTerm,currStatus\r\n" .
        "L-2001,\x93Sky\x94,O\x92Brien,sky.obrien@example.test,BSCS,2026FA,,A\r\n";
    }

    /** People export in eduTrac person-table shape. */
    public static function people(string $delimiter = ','): string
    {
        return self::BOM . self::csv(['fname', 'lname', 'email'], [
            ['Avery ', ' Quill', 'avery.quill@example.test '],
            ['Existing', 'Person', 'EXISTING.PERSON@example.test'],
            ['Indigo', 'Park', 'indigo.park@example.test'],
            ['Indigo', 'Park', 'Indigo.Park@example.test'],
            ['', 'Blank', 'blank.given@example.test'],
            [str_repeat('Jordanna', 30), 'Reyes', 'jordanna.reyes@example.test'],
            ["=HYPERLINK(\"http://fictional.invalid\")", 'Tanaka', 'kai.tanaka@example.test'],
            ['Valid', 'Person', 'not-an-email'],
        ], $delimiter);
    }

    /** Program export in eduTrac acad_program shape. */
    public static function programs(string $delimiter = ','): string
    {
        return self::BOM . self::csv(['progID', 'acadProgCode', 'acadProgTitle', 'status'], [
            ['P-1 ', 'hist ', 'History ', 'A'],
            ['P-2', 'HIST', 'History duplicate', 'A'],
            ['p-1', 'Hist', 'History mixed case', 'A'],
            ['P-4', '', 'Blank code', 'A'],
            ['P-5', 'ENGL', "=cmd|' /C calc'!A0", 'A'],
            ['P-6', 'MATH', str_repeat('Mathematics ', 40), 'A'],
            ['P-7', 'ARTS', 'Fine Arts', 'A'],
        ], $delimiter);
    }

    /** @param list<string> $headers @param list<list<string>> $rows */
    private static function csv(array $headers, array $rows, string $delimiter): string
    {
        $stream = fopen('php://temp', 'w+b');
        fputcsv($stream, $headers, $delimiter, '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, $delimiter, '"', '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);
        return str_replace("\n", "\r\n", $csv);
    }
}
