<?php

declare(strict_types=1);

namespace Domain\AcademicRecord;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/** Frozen membership of one atomic approval. The credit streams retain each applicability decision. */
final class WorkReuseGroup
{
    public const string TYPE = 'work_reuse_group';
    public const int LIMIT = 20;

    public static function validate(array $payload): void
    {
        $ids = $payload['credit_ids'] ?? null;
        if (
            count($payload) !== 3 || !is_array($ids) || !array_is_list($ids) ||
            $ids === [] || count($ids) > self::LIMIT
        ) {
            throw new CorruptHistoryException();
        }
        foreach ([$payload['student_id'] ?? null, $payload['assignment_id'] ?? null, ...$ids] as $id) {
            try {
                if (!is_string($id) || new EntityId($id)->value !== $id) {
                    throw new CorruptHistoryException();
                }
            } catch (InvalidArgumentException) {
                throw new CorruptHistoryException();
            }
        }
        foreach ($ids as $index => $id) {
            if ($index > 0 && strcmp($ids[$index - 1], $id) >= 0) {
                throw new CorruptHistoryException();
            }
        }
    }
}
