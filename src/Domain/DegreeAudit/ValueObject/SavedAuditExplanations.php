<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\EventSourcing\CorruptHistoryException;

/**
 * The readable degree audit, with its per-course explanations, frozen when a review is saved.
 *
 * It is built once, at save time, from the same frozen snapshot the review keeps, and stored beside that
 * snapshot (never inside it, so snapshot fingerprints that graduation decisions rely on stay unchanged).
 * Later reads show it exactly as saved; nothing is rebuilt with a later engine, catalog or report builder.
 * Earlier saved reviews have no block and show that explanations were not recorded.
 *
 * In-progress courses are not listed individually: an ungraded registration can later be removed by an
 * early drop, and removed coursework must not reappear through a saved review. Each group keeps only the
 * number of in-progress courses it had. Completed, graded work cannot be removed that way.
 */
final readonly class SavedAuditExplanations
{
    public const int FORMAT = 1;
    public const int MAX_BYTES = 196608;
    private const array KEYS = ['format', 'snapshot_fingerprint', 'components', 'digest'];
    private const array OMITTED_KEYS = ['format', 'snapshot_fingerprint', 'omitted'];

    /**
     * Builds the block for a snapshot being saved now.
     *
     * @return array<string,mixed>
     */
    public static function capture(DegreeProgressSnapshot $snapshot): array
    {
        $d = $snapshot->data;
        $view = DegreeAuditReport::attach(new StudentDegreeProgress(
            DegreeProgressDetails::combined($d['result'], $d['components'], $d['inputs']),
        )->describe());
        $components = [];
        foreach ($d['result']['components'] as $index => $unused) {
            $component = $view['components'][$index] ?? [];
            $report = $component['progress']['report'] ?? null;
            $components[] = [
                'label' => (string) ($component['label'] ?? ''),
                'report' => is_array($report) ? self::withholdInProgress($report) : null,
            ];
        }
        $block = [
            'format' => self::FORMAT,
            'snapshot_fingerprint' => $snapshot->fingerprint(),
            'components' => $components,
            'digest' => self::digest($components),
        ];
        if (strlen(json_encode($block, JSON_THROW_ON_ERROR)) > self::MAX_BYTES) {
            return [
                'format' => self::FORMAT,
                'snapshot_fingerprint' => $snapshot->fingerprint(),
                'omitted' => 'size',
            ];
        }
        return $block;
    }

    /** Structural and binding checks only; a saved block is never compared with a rebuilt one. */
    public static function validate(mixed $block, DegreeProgressSnapshot $snapshot): void
    {
        if (!is_array($block) || ($block['format'] ?? null) !== self::FORMAT) {
            throw new CorruptHistoryException();
        }
        $keys = array_keys($block);
        sort($keys);
        $omitted = array_key_exists('omitted', $block);
        $expected = $omitted ? self::OMITTED_KEYS : self::KEYS;
        sort($expected);
        if (
            $keys !== $expected ||
            !is_string($block['snapshot_fingerprint']) ||
            !hash_equals($snapshot->fingerprint(), $block['snapshot_fingerprint'])
        ) {
            throw new CorruptHistoryException();
        }
        if ($omitted) {
            if ($block['omitted'] !== 'size') {
                throw new CorruptHistoryException();
            }
            return;
        }
        $components = $block['components'];
        if (
            !is_array($components) ||
            !array_is_list($components) ||
            count($components) !== count($snapshot->data['components']) ||
            strlen(json_encode($block, JSON_THROW_ON_ERROR)) > self::MAX_BYTES ||
            !is_string($block['digest']) ||
            !hash_equals(self::digest($components), $block['digest'])
        ) {
            throw new CorruptHistoryException();
        }
        foreach ($components as $component) {
            if (
                !is_array($component) ||
                array_keys($component) !== ['label', 'report'] ||
                !is_string($component['label']) ||
                !($component['report'] === null || is_array($component['report']))
            ) {
                throw new CorruptHistoryException();
            }
        }
    }

    /**
     * The student-safe view for ordinary readers: labels and frozen reports only, or why they are absent.
     *
     * @return array<string,mixed>
     */
    public static function view(?array $block): array
    {
        if ($block === null) {
            return ['status' => 'not_recorded'];
        }
        if (isset($block['omitted'])) {
            return ['status' => 'omitted_size'];
        }
        return ['status' => 'recorded', 'components' => $block['components']];
    }

    /** @param array<string,mixed> $report */
    private static function withholdInProgress(array $report): array
    {
        foreach ($report['groups'] ?? [] as $index => $group) {
            $rows = [];
            $withheld = 0;
            foreach ($group['rows'] ?? [] as $row) {
                if (($row['status'] ?? null) === DegreeAuditReport::IN_PROGRESS) {
                    $withheld++;
                    continue;
                }
                $rows[] = $row;
            }
            $report['groups'][$index]['rows'] = $rows;
            if ($withheld > 0) {
                $report['groups'][$index]['in_progress_not_listed'] = $withheld;
            }
        }
        $report['unused'] = array_values(array_filter(
            $report['unused'] ?? [],
            static fn(array $row): bool => ($row['status'] ?? null) !== DegreeAuditReport::IN_PROGRESS,
        ));
        return $report;
    }

    private static function digest(array $components): string
    {
        return hash('sha256', json_encode(self::canonical($components), JSON_THROW_ON_ERROR));
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        return array_map(self::canonical(...), $value);
    }
}
