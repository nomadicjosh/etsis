<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeProgressRecordQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressRecordService $records)
    {
    }

    public function handle(DegreeProgressRecordQuery|Query $query): array
    {
        /** @var DegreeProgressRecordQuery $query */
        return $this->records->show($query->student, $query->pursuit, $query->id, $query->channel);
    }
}
