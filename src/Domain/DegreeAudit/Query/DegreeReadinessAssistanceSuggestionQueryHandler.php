<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAssistanceService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeReadinessAssistanceSuggestionQueryHandler implements QueryHandler
{
    public function __construct(private DegreeAssistanceService $assistance)
    {
    }

    public function handle(DegreeReadinessAssistanceSuggestionQuery|Query $query): array
    {
        /** @var DegreeReadinessAssistanceSuggestionQuery $query */
        return $this->assistance->suggest($query->degree, $query->consent, $query->revision);
    }
}
