<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionProgramCorrectionService;

final readonly class AdmissionProgramCorrectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionProgramCorrectionService $programs)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionProgramCorrectionReceiptQuery|Query $query): array
    {
        /** @var AdmissionProgramCorrectionReceiptQuery $query */
        return $this->programs->receipt($query->application, $query->reviewToken);
    }
}
