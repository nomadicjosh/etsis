<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionProgramCorrectionService;

final readonly class AdmissionProgramQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionProgramCorrectionService $programs)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionProgramQuery|Query $query): array
    {
        /** @var AdmissionProgramQuery $query */
        return $this->programs->current($query->application);
    }
}
