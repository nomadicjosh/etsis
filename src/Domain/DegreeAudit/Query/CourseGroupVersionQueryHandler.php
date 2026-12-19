<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Published versions are historical facts. */
final readonly class CourseGroupVersionQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupVersionQuery|Query $query): array
    {
        /** @var CourseGroupVersionQuery $query */
        return $this->groups->version($query->id, $query->version);
    }
}
