<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\ClosedAttemptMarks;

final readonly class ArchivedMarkAttributionQueryHandler implements QueryHandler
{
    public function __construct(private ClosedAttemptMarks $marks)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ArchivedMarkAttributionQuery|Query $query): array
    {
        /** @var ArchivedMarkAttributionQuery $query */
        $q = $query;
        return $this->marks->attributed(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->kind,
            $q->mark,
            $q->version,
            $q->operation,
            $q->sourceHash,
            $q->evidence,
            $q->reason,
            $q->verified,
            $q->attributionVersion,
            $q->target,
        );
    }
}
