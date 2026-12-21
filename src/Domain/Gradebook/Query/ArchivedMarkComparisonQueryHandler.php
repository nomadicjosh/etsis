<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\ClosedAttemptMarks;

final readonly class ArchivedMarkComparisonQueryHandler implements QueryHandler
{
    public function __construct(private ClosedAttemptMarks $marks)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ArchivedMarkComparisonQuery|Query $query): array
    {
        /** @var ArchivedMarkComparisonQuery $query */
        $q = $query;
        return $this->marks->compare(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->kind,
            $q->mark,
            $q->version,
            $q->current,
            $q->otherRemoved,
            $q->withdrawalSequence,
        );
    }
}
