<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentReportExportPageQueryHandler implements QueryHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(StudentReportExportPageQuery|Query $query): array
    {
        /** @var StudentReportExportPageQuery $query */
        return $this->service->export($query->report, $query->revision, $query->after);
    }
}
