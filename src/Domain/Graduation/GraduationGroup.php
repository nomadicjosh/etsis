<?php

declare(strict_types=1);

namespace Domain\Graduation;

use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

final class GraduationGroup
{
    public const string TYPE = 'graduation_group';

    /** @return list<array{student_id: string, pursuit_id: string, operation_id: string}> */
    public static function members(array $reviews): array
    {
        return array_values(array_map(static fn (array $review): array => [
            'student_id' => $review['student_id'],
            'pursuit_id' => $review['pursuit_id'],
            'operation_id' => $review['operation_id'],
        ], $reviews));
    }

    public static function reference(array $members): EntityId
    {
        return PublishedGradeId::forVersion(
            new EntityId($members[0]['operation_id']),
            self::TYPE . ':' . hash('sha256', json_encode($members, JSON_THROW_ON_ERROR)),
        );
    }

    public static function validate(mixed $members, string $reference): void
    {
        if (!is_array($members) || !array_is_list($members) || count($members) < 1 || count($members) > 10) {
            throw new CorruptHistoryException();
        }
        $pursuits = $operations = [];
        foreach ($members as $member) {
            if (!is_array($member) || count($member) !== 3) {
                throw new CorruptHistoryException();
            }
            foreach (['student_id', 'pursuit_id', 'operation_id'] as $key) {
                if (!is_string($member[$key] ?? null)) {
                    throw new CorruptHistoryException();
                }
                try {
                    if (new EntityId($member[$key])->value !== $member[$key]) {
                        throw new CorruptHistoryException();
                    }
                } catch (InvalidArgumentException) {
                    throw new CorruptHistoryException();
                }
            }
            if (isset($pursuits[$member['pursuit_id']]) || isset($operations[$member['operation_id']])) {
                throw new CorruptHistoryException();
            }
            $pursuits[$member['pursuit_id']] = $operations[$member['operation_id']] = true;
        }
        if (self::reference(self::members($members))->value !== $reference) {
            throw new CorruptHistoryException();
        }
    }
}
