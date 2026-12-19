<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionProgramCorrectionService;

final readonly class AdmissionProgramChoicesQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionProgramCorrectionService $programs)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionProgramChoicesQuery|Query $query): array
    {
        /** @var AdmissionProgramChoicesQuery $query */
        return $this->programs->choices($query->application, $query->search, $query->after);
    }
}
