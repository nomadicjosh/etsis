<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class OpenedDegreeRequirementsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(OpenedDegreeRequirementsQuery|Query $query): array
    {
        /** @var OpenedDegreeRequirementsQuery $query */
        return $this->requirements->opened($query->program, $query->year, $query->specialization);
    }
}
