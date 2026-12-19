<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class AdmissionCaseworkQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionCaseworkQuery|Query $query): array
    {
        /** @var AdmissionCaseworkQuery $query */
        return $this->casework->view($query->application);
    }
}
