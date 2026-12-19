<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateCourseApprovalService;

final readonly class GraduateCourseApprovalQueryHandler implements QueryHandler
{
    public function __construct(private GraduateCourseApprovalService $approvals)
    {
    }

    public function handle(GraduateCourseApprovalQuery|Query $query): array
    {
        /** @var GraduateCourseApprovalQuery $query */
        return $this->approvals->view(
            $query->student,
            $query->section,
            $query->pursuit,
        );
    }
}
