<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentReportQueryHandler implements QueryHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(StudentReportQuery|Query $query): array
    {
        /** @var StudentReportQuery $query */
        return $this->service->view($query->report);
    }
}
