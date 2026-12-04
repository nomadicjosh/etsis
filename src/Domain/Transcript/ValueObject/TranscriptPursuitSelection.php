<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\EventSourcing\CorruptHistoryException;

use function Codefy\Framework\Helpers\trans;

/** One explicit set of original pursuits. An empty set requests the whole academic record. */
final class TranscriptPursuitSelection
{
    public static function ids(array $ids): array
    {
        if (!array_is_list($ids) || count($ids) > 20 || count(array_unique($ids, SORT_REGULAR)) !== count($ids)) {
            self::invalid();
        }
        foreach ($ids as $id) {
            if (!is_string($id)) {
                self::invalid();
            }
            new EntityId($id);
        }
        sort($ids, SORT_STRING);
        return $ids;
    }

    /** Earlier single-pursuit evidence remains a genuine single choice; it is never regrouped. */
    public static function retained(array $document): array
    {
        $scope = $document['work_scope'] ?? null;
        if ($scope === null) {
            return [];
        }
        if (!is_array($scope) || (!isset($scope['assignment_id']) && !is_array($scope['assignment_ids'] ?? null))) {
            throw new CorruptHistoryException();
        }
        try {
            return self::ids(isset($scope['assignment_id']) ? [$scope['assignment_id']] : $scope['assignment_ids']);
        } catch (\InvalidArgumentException) {
            throw new CorruptHistoryException();
        }
    }

    private static function invalid(): never
    {
        throw new ValidationException([['field' => 'assignment_ids', 'message' => trans(
            'Choose at most twenty distinct program pursuits, or choose all academic work.'
        )]]);
    }
}
