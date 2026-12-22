<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StudentReportSharesQueryHandler implements QueryHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(StudentReportSharesQuery|Query $query): array
    {
        /** @var StudentReportSharesQuery $query */
        return $this->service->shares($query->report, $query->after);
    }
}
