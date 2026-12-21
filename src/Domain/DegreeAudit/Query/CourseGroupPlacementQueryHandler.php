<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentGroupAllocationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class CourseGroupPlacementQueryHandler implements QueryHandler
{
    public function __construct(private StudentGroupAllocationService $allocations)
    {
    }

    public function handle(CourseGroupPlacementQuery|Query $query): array
    {
        /** @var CourseGroupPlacementQuery $query */
        return $this->allocations->preview($query->student, $query->assignment);
    }
}
