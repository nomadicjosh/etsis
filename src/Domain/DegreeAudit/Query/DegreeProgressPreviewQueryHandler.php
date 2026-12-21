<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeProgressPreviewQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressService $progress)
    {
    }

    public function handle(DegreeProgressPreviewQuery|Query $query): array
    {
        /** @var DegreeProgressPreviewQuery $query */
        return $this->progress->preview($query->student, $query->assignment);
    }
}
