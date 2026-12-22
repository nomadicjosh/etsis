<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportExportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class LatestReportExportQueryHandler implements QueryHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(LatestReportExportQuery|Query $query): ?array
    {
        /** @var LatestReportExportQuery $query */
        return $this->service->latest($query->report);
    }
}
