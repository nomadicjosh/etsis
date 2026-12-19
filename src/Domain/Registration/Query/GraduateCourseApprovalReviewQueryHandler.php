<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateCourseApprovalService;

final readonly class GraduateCourseApprovalReviewQueryHandler implements QueryHandler
{
    public function __construct(private GraduateCourseApprovalService $approvals)
    {
    }

    public function handle(GraduateCourseApprovalReviewQuery|Query $query): array
    {
        /** @var GraduateCourseApprovalReviewQuery $query */
        return $this->approvals->review(
            $query->student,
            $query->section,
            $query->pursuit,
            $query->action,
            $query->version,
            $query->reason,
        );
    }
}
