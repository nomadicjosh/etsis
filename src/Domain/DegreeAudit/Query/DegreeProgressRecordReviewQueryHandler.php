<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class DegreeProgressRecordReviewQueryHandler implements QueryHandler
{
    public function __construct(private DegreeProgressRecordService $records)
    {
    }

    public function handle(DegreeProgressRecordReviewQuery|Query $query): array
    {
        /** @var DegreeProgressRecordReviewQuery $query */
        return $this->records->review($query->student, $query->pursuit, $query->reason);
    }
}
