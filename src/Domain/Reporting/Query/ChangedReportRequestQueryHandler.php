<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ChangedReportRequestQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ChangedReportRequestQuery|Query $query): array
    {
        /** @var ChangedReportRequestQuery $query */
        return $this->service->changed($query->id, $query->operation, $query->version, $query->change);
    }
}
