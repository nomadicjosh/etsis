<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Repeats the publish proof and replay checks and records nothing. */
final readonly class CourseGroupPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupPublicationQuery|Query $query): array
    {
        /** @var CourseGroupPublicationQuery $query */
        return $this->groups->publication($query->id, $query->token);
    }
}
