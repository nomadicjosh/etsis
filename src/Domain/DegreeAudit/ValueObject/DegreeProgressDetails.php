<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;

/** Describe group minimums and approved matches for readers without changing captured results or replay fingerprints. */
final class DegreeProgressDetails
{
    /** Keep display-only annotations out of both capture and reproduction of the protected result. */
    public static function calculation(#[\SensitiveParameter] array $result): array
    {
        foreach ($result['components'] ?? [] as $index => $component) {
            foreach ($component['progress']['records'] ?? [] as $position => $record) {
                unset($record['ordering_on'], $record['transfer_source']);
                $result['components'][$index]['progress']['records'][$position] = $record;
            }
        }
        return $result;
    }

    public static function combined(
        #[\SensitiveParameter] array $result,
        #[\SensitiveParameter] array $components,
        #[\SensitiveParameter] array $inputs,
    ): array {
        foreach ($result['components'] ?? [] as $index => $row) {
            $component = $components[$index] ?? throw new CorruptHistoryException();
            $result['components'][$index]['progress'] = self::describe($row['progress'], $component, $inputs);
        }
        return $result;
    }

    public static function describe(
        #[\SensitiveParameter] array $progress,
        #[\SensitiveParameter] array $component,
        #[\SensitiveParameter] array $inputs,
    ): array {
        $courses = array_column($inputs, 'course_id', 'id');
        if (count($courses) !== count($inputs)) {
            throw new CorruptHistoryException();
        }
        foreach ($progress['allocation']['groups'] ?? [] as $index => $group) {
            foreach ($group['course_review'] ?? [] as $position => $target) {
                $attempts = [];
                foreach ($target['attempts'] as $attempt) {
                    unset($attempt['approval_kind']);
                    if ($attempt['via_substitution']) {
                        $course = $courses[$attempt['work_id']] ?? throw new CorruptHistoryException();
                        $attempt['approval_kind'] = $course === $target['course_id'] ? 'publication' : 'substitution';
                    }
                    $attempts[] = $attempt;
                }
                $progress['allocation']['groups'][$index]['course_review'][$position]['attempts'] = $attempts;
            }
            unset($progress['allocation']['groups'][$index]['minimum_reductions']);
            $changes = self::groupReductions($component, $group);
            if ($changes !== []) {
                $progress['allocation']['groups'][$index]['minimum_reductions'] = $changes;
            }
        }
        return $progress;
    }

    /** Compare the same retained component and group publication, even when groups are reused. */
    private static function groupReductions(array $component, array $group): array
    {
        $id = $group['id'] ?? null;
        if (!is_string($id) || !is_string($group['version_id'] ?? null)) {
            throw new CorruptHistoryException();
        }
        $publication = $component['requirements']['group_details'][$id] ?? throw new CorruptHistoryException();
        if (($publication['version_id'] ?? null) !== $group['version_id']) {
            throw new CorruptHistoryException();
        }
        $effective = $component['effective']['groups'][$id] ?? throw new CorruptHistoryException();
        $changes = [];
        foreach (RequirementAdjustmentDefinition::GROUP_MINIMUMS as $key) {
            $published = $publication['definition'][$key] ?? null;
            $required = $effective[$key] ?? null;
            if ($published === $required) {
                continue;
            }
            if (!is_int($published) || !is_int($required) || $required < 0 || $required > $published) {
                throw new CorruptHistoryException();
            }
            $scale = $key === 'min_courses' ? 1000 : 1;
            $changes[] = [
                'key' => $key,
                'published_milli' => $published * $scale,
                'required_milli' => $required * $scale,
            ];
        }
        return $changes;
    }
}
