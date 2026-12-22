<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportExportService;
use Domain\Reporting\ValueObject\ReportExportDownload;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportExportDownloadQueryHandler implements QueryHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(ReportExportDownloadQuery|Query $query): ReportExportDownload
    {
        /** @var ReportExportDownloadQuery $query */
        return $this->service->download($query->report, $query->export);
    }
}
