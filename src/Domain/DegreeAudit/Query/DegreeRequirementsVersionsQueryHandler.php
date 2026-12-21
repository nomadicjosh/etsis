<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsVersionsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(DegreeRequirementsVersionsQuery|Query $query): array
    {
        /** @var DegreeRequirementsVersionsQuery $query */
        return $this->requirements->versions($query->id, $query->cursor);
    }
}
