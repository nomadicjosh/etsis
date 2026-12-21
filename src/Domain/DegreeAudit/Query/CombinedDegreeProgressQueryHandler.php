<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class CombinedDegreeProgressQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressService $progress)
    {
    }

    public function handle(CombinedDegreeProgressQuery|Query $query): array
    {
        /** @var CombinedDegreeProgressQuery $query */
        return $this->progress->combined($query->student, $query->assignment);
    }
}
