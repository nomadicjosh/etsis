<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Read with the catalog management permission. */
final readonly class CourseGroupInstitutionsQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CourseGroupInstitutionsQuery|Query $query): array
    {
        /** @var CourseGroupInstitutionsQuery $query */
        return $this->groups->institutionChoices($query->search, $query->after);
    }
}
