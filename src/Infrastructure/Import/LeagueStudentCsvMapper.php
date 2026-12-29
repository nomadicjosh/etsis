<?php

declare(strict_types=1);

namespace Infrastructure\Import;

use Domain\Import\Service\StudentCsvMapper;
use Domain\Import\ValueObject\StudentImportRow;
use InvalidArgumentException;
use League\Csv\Reader;

use function Codefy\Framework\Helpers\trans;

final readonly class LeagueStudentCsvMapper implements StudentCsvMapper
{
    public function prepare(
        #[\SensitiveParameter] string $csv,
        array $mapping,
        string $delimiter,
    ): array {
        $csv = CsvText::withoutBom($csv);
        if (
            $csv === '' || strlen($csv) > 2097152 || !mb_check_encoding($csv, 'UTF-8') ||
            str_contains($csv, "\0") || !in_array($delimiter, [',', ';', "\t"], true)
        ) {
            throw new InvalidArgumentException(trans(
                'Choose a UTF-8 student CSV up to 2 MB. Save files from older systems as UTF-8 first.',
            ));
        }
        $reader = Reader::fromString($csv)->setDelimiter($delimiter)->setEscape('');
        $headers = array_map(static fn(mixed $label): string => trim((string) $label), array_values($reader->nth(0)));
        if ($headers === [] || count($headers) > 40 || count(array_unique($headers)) !== count($headers)) {
            throw new InvalidArgumentException(trans('Use 1–40 distinct CSV column headers.'));
        }
        foreach ($headers as $label) {
            if ($label === '' || mb_strlen($label) > 120 || preg_match('/[\x00-\x1F\x7F]/', $label) === 1) {
                throw new InvalidArgumentException(trans('Use printable CSV column headers up to 120 characters.'));
            }
        }
        if ($mapping !== []) {
            $allowed = [...StudentImportRow::REQUIRED, ...StudentImportRow::OPTIONAL];
            if (
                array_diff(StudentImportRow::REQUIRED, array_keys($mapping)) !== [] ||
                array_diff(array_keys($mapping), $allowed) !== []
            ) {
                throw new InvalidArgumentException(trans('Map each required student field to a CSV column.'));
            }
            foreach ($mapping as $index) {
                if (!is_int($index) || $index < 0 || $index >= count($headers)) {
                    throw new InvalidArgumentException(trans('Choose valid CSV columns for the student fields.'));
                }
            }
            if (count(array_unique($mapping)) !== count($mapping)) {
                throw new InvalidArgumentException(trans('Map each student field to a distinct CSV column.'));
            }
        }
        $rows = [];
        $first = true;
        foreach ($reader->getRecords() as $values) {
            if ($first) {
                $first = false;
                continue;
            }
            if ($values === [null] || $values === [] || $values === ['']) {
                continue;
            }
            if (count($rows) >= 5000 || count($values) !== count($headers)) {
                throw new InvalidArgumentException(trans(
                    'Use at most 5,000 students with the same column count as the header. Check the delimiter.',
                ));
            }
            $row = ['row' => count($rows) + 2];
            foreach ($mapping as $field => $index) {
                $row[$field] = (string) ($values[$index] ?? '');
            }
            $rows[] = $row;
        }
        if ($rows === []) {
            throw new InvalidArgumentException(trans('Include at least one student after the CSV header.'));
        }
        return ['headers' => $headers, 'rows' => $mapping === [] ? [] : $rows];
    }
}
