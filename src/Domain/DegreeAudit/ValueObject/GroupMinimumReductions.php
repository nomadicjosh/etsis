<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;

/** Describe group minimums for readers without changing captured results or replay fingerprints. */
final class GroupMinimumReductions
{
    public static function combined(
        #[\SensitiveParameter] array $result,
        #[\SensitiveParameter] array $components,
    ): array {
        foreach ($result['components'] ?? [] as $index => $row) {
            $component = $components[$index] ?? throw new CorruptHistoryException();
            $result['components'][$index]['progress'] = self::describe($row['progress'], $component);
        }
        return $result;
    }

    public static function describe(
        #[\SensitiveParameter] array $progress,
        #[\SensitiveParameter] array $component,
    ): array {
        foreach ($progress['allocation']['groups'] ?? [] as $index => $group) {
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
