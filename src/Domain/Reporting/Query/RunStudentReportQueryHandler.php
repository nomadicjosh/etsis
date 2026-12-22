<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RunStudentReportQueryHandler implements QueryHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(RunStudentReportQuery|Query $query): array
    {
        /** @var RunStudentReportQuery $query */
        return $this->service->run($query->report, $query->after);
    }
}
