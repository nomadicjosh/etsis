<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeProgressRecordsQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressRecordService $records)
    {
    }

    public function handle(DegreeProgressRecordsQuery|Query $query): array
    {
        /** @var DegreeProgressRecordsQuery $query */
        return $this->records->listing($query->student, $query->pursuit, $query->channel, $query->after);
    }
}
