<?php

declare(strict_types=1);

namespace Domain\Gradebook\ValueObject;

/** Minimal disposable archive row. Never carries names, grades, reasons, actors, or full snapshots. */
final class GradeCertificationSummary
{
    public static function fromRecord(#[\SensitiveParameter] array $record): array
    {
        $snapshot = new GradeCertificationSnapshot($record['snapshot']);
        return [
            'id' => $record['operation_id'],
            'section_id' => $record['section_id'],
            'position' => $record['version'],
            'recorded_at' => $record['recorded_at'],
            'student_count' => count($snapshot->data['rows']),
            'history_gaps' => (int) $snapshot->historyGaps,
            'source_hash' => $snapshot->fingerprint(),
        ];
    }

    public static function matches(?array $row, array $expected): bool
    {
        if ($row === null || count($row) !== count($expected)) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (
                !array_key_exists($key, $row) || (
                is_int($value) ? (string) $row[$key] !== (string) $value : $row[$key] !== $value
                )
            ) {
                return false;
            }
        }
        return true;
    }

    public static function display(array $verified): array
    {
        return [
            'operation_id' => $verified['id'],
            'version' => (int) $verified['position'],
            'recorded_at' => $verified['recorded_at'],
            'student_count' => (int) $verified['student_count'],
            'history_gaps' => (bool) $verified['history_gaps'],
            'matches_current' => null,
        ];
    }
}
