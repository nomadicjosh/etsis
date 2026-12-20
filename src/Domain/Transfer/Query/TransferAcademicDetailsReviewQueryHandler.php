<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAcademicDetailsService;

final readonly class TransferAcademicDetailsReviewQueryHandler implements QueryHandler
{
    public function __construct(private TransferAcademicDetailsService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAcademicDetailsReviewQuery|Query $query): array
    {
        /** @var TransferAcademicDetailsReviewQuery $query */
        return $this->service->review(
            $query->student,
            $query->award,
            $query->academicOn,
            $query->version,
            $query->reason,
            $query->completedOn,
            $query->effectiveOn,
            $query->term,
        );
    }
}
