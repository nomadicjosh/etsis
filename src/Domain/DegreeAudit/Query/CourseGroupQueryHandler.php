<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Read with the catalog management permission. */
final readonly class CourseGroupQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupQuery|Query $query): array
    {
        /** @var CourseGroupQuery $query */
        return $this->groups->view($query->id);
    }
}
