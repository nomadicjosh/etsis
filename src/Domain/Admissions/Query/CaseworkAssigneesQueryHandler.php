<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class CaseworkAssigneesQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CaseworkAssigneesQuery|Query $query): array
    {
        /** @var CaseworkAssigneesQuery $query */
        return $this->casework->assignees($query->search, $query->after);
    }
}
