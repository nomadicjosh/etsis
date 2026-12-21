<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeAssistanceService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeReadinessAssistancePreviewQueryHandler implements QueryHandler
{
    public function __construct(private DegreeAssistanceService $assistance)
    {
    }

    public function handle(DegreeReadinessAssistancePreviewQuery|Query $query): array
    {
        /** @var DegreeReadinessAssistancePreviewQuery $query */
        return $this->assistance->preview($query->degree);
    }
}
