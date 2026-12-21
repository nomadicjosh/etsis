<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsPageQueryHandler implements QueryHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(DegreeRequirementsPageQuery|Query $query): array
    {
        /** @var DegreeRequirementsPageQuery $query */
        return $this->requirements->page($query->program, $query->after, $query->specialization);
    }
}
