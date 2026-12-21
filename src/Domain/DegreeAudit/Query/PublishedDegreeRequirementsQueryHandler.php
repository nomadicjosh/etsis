<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class PublishedDegreeRequirementsQueryHandler implements QueryHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(PublishedDegreeRequirementsQuery|Query $query): array
    {
        /** @var PublishedDegreeRequirementsQuery $query */
        return $this->requirements->publication($query->id, $query->token);
    }
}
