<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportExportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CancelledReportExportQueryHandler implements QueryHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(CancelledReportExportQuery|Query $query): array
    {
        /** @var CancelledReportExportQuery $query */
        return $this->service->cancelled($query->report, $query->export);
    }
}
