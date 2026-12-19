<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** The review only seals a proof for this actor; publishing re-checks every fact. */
final readonly class CourseGroupPublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupPublicationReviewQuery|Query $query): array
    {
        /** @var CourseGroupPublicationReviewQuery $query */
        return $this->groups->review($query->id, $query->reason);
    }
}
