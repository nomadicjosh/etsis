<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class AdmissionApplicantQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionApplicantQuery|Query $query): array
    {
        /** @var AdmissionApplicantQuery $query */
        return $this->casework->applicant($query->application);
    }
}
