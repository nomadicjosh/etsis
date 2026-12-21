<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class ReplacementCourseVersionsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(ReplacementCourseVersionsQuery|Query $query): array
    {
        /** @var ReplacementCourseVersionsQuery $query */
        return $this->adjustments->replacementVersions(
            $query->student,
            $query->assignment,
            $query->course,
            $query->cursor,
            $query->specialization,
        );
    }
}
