<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeRequirementsPublicationReviewQueryHandler implements QueryHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(DegreeRequirementsPublicationReviewQuery|Query $query): array
    {
        /** @var DegreeRequirementsPublicationReviewQuery $query */
        return $this->requirements->review($query->id, $query->reason);
    }
}
