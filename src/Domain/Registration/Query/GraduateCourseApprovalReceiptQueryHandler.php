<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateCourseApprovalService;

final readonly class GraduateCourseApprovalReceiptQueryHandler implements QueryHandler
{
    public function __construct(private GraduateCourseApprovalService $approvals)
    {
    }

    public function handle(GraduateCourseApprovalReceiptQuery|Query $query): ?array
    {
        /** @var GraduateCourseApprovalReceiptQuery $query */
        return $this->approvals->receipt(
            $query->student,
            $query->section,
            $query->pursuit,
            $query->operation,
        );
    }
}
