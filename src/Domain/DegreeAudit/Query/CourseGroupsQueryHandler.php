<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Read with the catalog management permission. */
final readonly class CourseGroupsQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupsQuery|Query $query): array
    {
        /** @var CourseGroupsQuery $query */
        return $this->groups->page($query->search, $query->after, $query->publishedOnly);
    }
}
