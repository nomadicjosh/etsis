<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCorrectionService;

final readonly class AdmissionCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCorrectionService $corrections)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionCorrectionReviewQuery|Query $query): array
    {
        /** @var AdmissionCorrectionReviewQuery $query */
        return $this->corrections->review($query->application, $query->accept, $query->reason, $query->documents);
    }
}
