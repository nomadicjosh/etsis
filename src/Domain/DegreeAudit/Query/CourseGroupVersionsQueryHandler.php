<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Curated publication history for catalog managers. */
final readonly class CourseGroupVersionsQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupVersionsQuery|Query $query): array
    {
        /** @var CourseGroupVersionsQuery $query */
        return $this->groups->versions($query->id, $query->cursor);
    }
}
