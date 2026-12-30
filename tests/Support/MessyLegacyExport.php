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

    /**
     * Past course grades in eduTrac stac shape: [label, stacID, stuID, termCode, courseCode, sectionCode, attCred,
     * compCred, grade]. Students L-1001 (verified) and L-1014 (unverified) come from the student export.
     */
    public static function courseHistoryRows(): array
    {
        return [
            ['clean A, lower-case codes and spaces', 'C-1', 'L-1001', '2025fa ', 'hist-101', '01', '3', '3', 'a'],
            ['decimal comma credits', 'C-2', 'L-1001', '2025FA', 'MATH-110', '02', '3,5', '3,5', 'B'],
            ['withdrawn grade, repeat in a later term', 'C-3', 'L-1001', '2026FA', 'HIST-101', '', '3', '0', 'W'],
            ['incomplete grade', 'C-4', 'L-1001', '2026FA', 'MATH-110', '', '3.000', '', 'I'],
            ['unknown grade', 'C-5', 'L-1001', '2025FA', 'ARTS-100', '', '3', '', 'Z9'],
            ['future term', 'C-6', 'L-1001', '2027SP', 'HIST-101', '', '3', '', 'A'],
            ['unknown course', 'C-7', 'L-1001', '2025FA', 'NOPE-999', '', '3', '', 'A'],
            ['duplicate attempt ID (1)', 'C-8', 'L-1001', '2025FA', 'ARTS-100', '', '3', '', 'A'],
            ['duplicate attempt ID (2)', 'c-8', 'L-1001', '2025FA', 'ARTS-100', '', '3', '', 'A'],
            ['unverified student', 'C-9', 'L-1014', '2025FA', 'HIST-101', '', '3', '', 'A'],
            ['earned credits disagree with the grade', 'C-10', 'L-1001', '2026FA', 'ARTS-100', '', '3', '2', 'A'],
            ['spreadsheet formula', 'C-11', 'L-1001', '2025FA', 'ARTS-100', "=cmd|' /C calc'!A0", '3', '', 'A'],
            ['blank term', 'C-12', 'L-1001', '', 'HIST-101', '', '3', '', 'A'],
            ['same course twice in one term', 'C-13', 'L-1001', '2025FA', 'HIST-101', '', '3', '', 'B'],
        ];
    }

    public const array COURSE_HISTORY_HEADERS = ['stacID', 'stuID', 'termCode', 'courseCode', 'sectionCode',
        'attCred', 'compCred', 'grade'];

    public const array COURSE_HISTORY_MAPPING = ['external_id' => 0, 'student_source_id' => 1, 'term_code' => 2,
        'course_code' => 3, 'section_code' => 4, 'credits' => 5, 'credits_earned' => 6, 'grade' => 7];

    /** @param list<string>|null $labels only these rows, by label */
    public static function courseHistory(?array $labels = null): string
    {
        return self::BOM . self::csv(self::COURSE_HISTORY_HEADERS, self::pick(self::courseHistoryRows(), $labels), ',');
    }

    /**
     * Transfer credit in eduTrac transfer-credit shape: [label, trID, stuID, termCode, equivCourse, credits, grade,
     * institution, instCode, extCourse, extTitle, extGrade]. Some rows have no internal equivalent.
     */
    public static function transferRows(): array
    {
        return [
            ['clean transfer', 'T-1', 'L-1001', '2025FA', 'HIST-101', '3', 'A', 'Riverbend Community College', '',
                'HIS 110', 'World History', 'A-'],
            ['general elective equivalent', 'T-2', 'L-1001', '2025FA', 'ELEC-100', '4,0', 'B', 'Lakeside College',
                '', 'BIO 105', '', 'B'],
            ['missing internal equivalent', 'T-3', 'L-1001', '2025FA', '', '3', 'A', 'Lakeside College', '',
                'CHM 101', 'Chemistry', 'A'],
            ['failing grade', 'T-4', 'L-1001', '2025FA', 'ELEC-100', '3', 'W', 'Lakeside College', '', 'ENG 090',
                '', 'F'],
            ['unknown institution code', 'T-5', 'L-1001', '2025FA', 'ELEC-100', '3', 'A', 'Nowhere University',
                'NOWHERE', 'PHY 201', '', 'A'],
        ];
    }

    public const array TRANSFER_HEADERS = ['trID', 'stuID', 'termCode', 'equivCourse', 'credits', 'grade',
        'institution', 'instCode', 'extCourse', 'extTitle', 'extGrade'];

    public const array TRANSFER_MAPPING = ['external_id' => 0, 'student_source_id' => 1, 'term_code' => 2,
        'course_code' => 3, 'credits' => 4, 'grade' => 5, 'institution_name' => 6, 'institution_code' => 7,
        'external_course_code' => 8, 'external_course_title' => 9, 'recorded_grade' => 10];

    /** @param list<string>|null $labels only these rows, by label */
    public static function transfers(?array $labels = null): string
    {
        return self::BOM . self::csv(self::TRANSFER_HEADERS, self::pick(self::transferRows(), $labels), ',');
    }

    /**
     * Opening balances as a conversion summarizes eduTrac billing and payment tables: one balance per student and
     * term on the cutover date. [label, balID, stuID, termCode, currency, amount, asOf, memo]. Students L-1001 and
     * L-1002 are verified by the tests; L-1014 stays unverified.
     */
    public static function openingBalanceRows(): array
    {
        return [
            ['owed with a dollar sign', 'B-1', 'L-1001', '2026fa ', 'USD', '$1234.50', '2026-12-15', 'Fall balance'],
            ['credit balance in parentheses', 'B-2', 'L-1002', '2026FA', 'usd', '(250.00)', '2026-12-15', ''],
            ['zero balance', 'B-3', 'L-1001', '2025FA', 'USD', '0.00', '2026-12-15', ''],
            ['decimal comma', 'B-4', 'L-1002', '2025FA', 'USD', '75,25', '2026-12-15', 'Library fine'],
            ['thousands separator', 'B-5', 'L-1001', '2027SP', 'USD', '1,234.00', '2026-12-15', ''],
            ['unknown student', 'B-6', 'L-9999', '2026FA', 'USD', '10.00', '2026-12-15', ''],
            ['unverified student', 'B-7', 'L-1014', '2026FA', 'USD', '10.00', '2026-12-15', ''],
            ['duplicate balance ID (1)', 'B-8', 'L-1002', '2027SP', 'USD', '5.00', '2026-12-15', ''],
            ['duplicate balance ID (2)', 'b-8', 'L-1002', '2027SP', 'USD', '5.00', '2026-12-15', ''],
            ['future balance date', 'B-9', 'L-1002', '2027SP', 'USD', '5.00', '2027-03-01', ''],
            ['unknown currency', 'B-10', 'L-1001', '2027SP', 'XYZ', '5.00', '2026-12-15', ''],
            ['another currency', 'B-11', 'L-1001', '2027SP', 'CAD', '5.00', '2026-12-15', ''],
            ['same student and term twice', 'B-12', 'L-1001', '2026FA', 'USD', '15.00', '2026-12-15', ''],
            ['spreadsheet formula memo', 'B-13', 'L-1001', '2027SP', 'USD', '5.00', '2026-12-15',
                '=HYPERLINK("http://example.test")'],
            ['minus inside parentheses', 'B-14', 'L-1001', '2027SP', 'USD', '(-5.00)', '2026-12-15', ''],
        ];
    }

    public const array OPENING_BALANCE_HEADERS = ['balID', 'stuID', 'termCode', 'currency', 'balance', 'asOf',
        'memo'];

    public const array OPENING_BALANCE_MAPPING = ['external_id' => 0, 'student_source_id' => 1, 'term_code' => 2,
        'currency' => 3, 'amount' => 4, 'as_of' => 5, 'memo' => 6];

    /** @param list<string>|null $labels only these rows, by label */
    public static function openingBalances(?array $labels = null): string
    {
        $rows = self::pick(self::openingBalanceRows(), $labels);
        return self::BOM . self::csv(self::OPENING_BALANCE_HEADERS, $rows, ',');
    }

    /** @return list<list<string>> */
    private static function pick(array $rows, ?array $labels): array
    {
        return array_map(static fn(array $row): array => array_slice($row, 1), array_values(array_filter(
            $rows,
            static fn(array $row): bool => $labels === null || in_array($row[0], $labels, true),
        )));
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
