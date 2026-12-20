<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressService;

final readonly class SpecializationProgressQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressService $service)
    {
    }

    public function handle(SpecializationProgressQuery|Query $query): array
    {
        /** @var SpecializationProgressQuery $query */
        return $this->service->specialization($query->student, $query->assignment, $query->specialization);
    }
}
