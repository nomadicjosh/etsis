<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\AcademicRecord\WorkReuseGroup;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class WorkReuseGroupTest extends TestCase
{
    public function testMembershipRequiresOneBoundedOrderedListOfDistinctCreditsAndNoExtraFields(): void
    {
        $ids = [];
        for ($i = 0; $i <= WorkReuseGroup::LIMIT; ++$i) {
            $ids[] = EntityId::generate()->value;
        }
        sort($ids, SORT_STRING);
        $valid = [
            'student_id' => EntityId::generate()->value,
            'assignment_id' => EntityId::generate()->value,
            'credit_ids' => [$ids[0]],
        ];
        WorkReuseGroup::validate($valid);
        $invalid = [['extra' => true], ['student_id' => null], ['assignment_id' => 'unknown']];
        foreach ([[], $ids, [$ids[0], $ids[0]], [$ids[1], $ids[0]], [1 => $ids[0]], ['unknown']] as $list) {
            $invalid[] = ['credit_ids' => $list];
        }
        foreach ($invalid as $override) {
            try {
                WorkReuseGroup::validate($override + $valid);
                self::fail('Invalid coursework membership was accepted.');
            } catch (CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
}
