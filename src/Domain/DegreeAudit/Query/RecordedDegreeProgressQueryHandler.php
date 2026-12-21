<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class RecordedDegreeProgressQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressRecordService $records)
    {
    }

    public function handle(RecordedDegreeProgressQuery|Query $query): array
    {
        /** @var RecordedDegreeProgressQuery $query */
        return $this->records->recorded($query->student, $query->pursuit, $query->operation, $query->revision, $query->reason, $query->token);
    }
}
