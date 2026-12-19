<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionProgramCorrectionService;

final readonly class AdmissionProgramCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionProgramCorrectionService $programs)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionProgramCorrectionReviewQuery|Query $query): array
    {
        /** @var AdmissionProgramCorrectionReviewQuery $query */
        return $this->programs->review($query->application, $query->targetProgram, $query->reason);
    }
}
