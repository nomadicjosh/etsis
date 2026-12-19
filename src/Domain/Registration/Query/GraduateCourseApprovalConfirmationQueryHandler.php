<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateCourseApprovalService;

final readonly class GraduateCourseApprovalConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private GraduateCourseApprovalService $approvals)
    {
    }

    public function handle(GraduateCourseApprovalConfirmationQuery|Query $query): array
    {
        /** @var GraduateCourseApprovalConfirmationQuery $query */
        return $this->approvals->confirmed(
            $query->student,
            $query->section,
            $query->pursuit,
            $query->operation,
            $query->action,
            $query->version,
            $query->reason,
            $query->revision,
            $query->effectiveAt,
            $query->reviewToken,
        );
    }
}
