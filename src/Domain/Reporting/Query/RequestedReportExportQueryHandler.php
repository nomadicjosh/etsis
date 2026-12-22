<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportExportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RequestedReportExportQueryHandler implements QueryHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(RequestedReportExportQuery|Query $query): array
    {
        /** @var RequestedReportExportQuery $query */
        return $this->service->requested($query->report, $query->operation, $query->version);
    }
}
