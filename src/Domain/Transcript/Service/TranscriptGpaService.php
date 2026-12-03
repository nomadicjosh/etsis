<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Gradebook\Service\RetainedGradingReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;

/** Posted GPA contributions grouped by verified policy; no conversion or new repeat rule is inferred. */
final readonly class TranscriptGpaService
{
    public function __construct(private RetainedGradingReader $grading)
    {
    }

    /** Caller supplies verified academic inputs under the existing student read boundary. */
    public function summarize(#[\SensitiveParameter] array $work, HistoryReadBudget $budget): array
    {
        if (count($work) > 500) {
            throw new HistoryReadLimitException();
        }
        $eligible = array_values(array_filter($work, static fn(array $row): bool =>
            !in_array($row['status'], ['D', 'V'], true) && empty($row['continuing_education_only'])
            && ($row['basis'] ?? null) !== 'audit' && $row['attempted_milli'] > 0
            && ($row['grade']['counts_gpa'] ?? false)));
        $requested = [];
        $unknown = 0;
        foreach ($eligible as $row) {
            $grade = $row['grade'];
            if ($grade['scale_id'] === null || $grade['scale_version_id'] === null) {
                $unknown++;
                continue;
            }
            $requested[$grade['scale_id']][$grade['scale_version_id']] = new EntityId($grade['scale_version_id']);
        }
        ksort($requested);
        $groups = $byVersion = [];
        foreach ($requested as $scale => $versions) {
            $budget->checkTime();
            if (count($versions) > 201) {
                throw new HistoryReadLimitException();
            }
            ksort($versions);
            try {
                $definitions = $this->grading->selected(new EntityId($scale), array_values($versions), $budget);
            } catch (RecordNotFoundException) {
                throw new CorruptHistoryException();
            }
            foreach ($versions as $version => $id) {
                $budget->checkTime();
                $definition = $definitions[$version];
                $group = null;
                foreach ($groups as $index => $candidate) {
                    if ($candidate['scale_id'] === $scale && $candidate['definition']->samePolicy($definition)) {
                        $group = $index;
                        break;
                    }
                }
                if ($group === null) {
                    $group = count($groups);
                    $groups[] = ['number' => $group + 1, 'scale_id' => $scale, 'definition' => $definition,
                        'publications' => [], 'gpa_credits_milli' => 0, 'quality_points_milli' => 0];
                }
                $groups[$group]['publications'][] = ['scale_id' => $scale, 'version_id' => $version,
                    'definition_hash' => hash('sha256', json_encode($definition->definition, JSON_THROW_ON_ERROR))];
                $byVersion[$scale][$version] = $group;
            }
        }
        $contexts = [];
        foreach ($eligible as $row) {
            $budget->checkTime();
            $grade = $row['grade'];
            if ($grade['scale_version_id'] === null) {
                continue;
            }
            $group = $byVersion[$grade['scale_id']][$grade['scale_version_id']];
            $grades = array_column($groups[$group]['definition']->definition['grades'], null, 'code');
            $recorded = $grades[$grade['code']] ?? null;
            if ($recorded === null) {
                throw new CorruptHistoryException();
            }
            foreach (['points_milli', 'passes', 'counts_gpa'] as $field) {
                if ($recorded[$field] !== $grade[$field]) {
                    throw new CorruptHistoryException();
                }
            }
            $groups[$group]['gpa_credits_milli'] += $row['attempted_milli'];
            $groups[$group]['quality_points_milli'] += $row['quality_points_milli'];
            $contexts[$row['id']] = $group + 1;
        }
        foreach ($groups as &$group) {
            $group['gpa_milli'] = intdiv($group['quality_points_milli'] * 1000, $group['gpa_credits_milli']);
            unset($group['scale_id'], $group['definition']);
        }
        unset($group);
        $determined = count($groups) === 1 && $unknown === 0;
        return ['review' => [
            'status' => $eligible === [] ? 'not_applicable' : ($determined ? 'determined' : 'undetermined'),
            'groups' => $groups, 'unknown_records' => $unknown,
            'value_milli' => $determined ? $groups[0]['gpa_milli'] : null,
        ], 'contexts' => $contexts];
    }
}
