<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportStudentPopulationQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(ReportStudentPopulationQuery|Query $query): array
    {
        /** @var ReportStudentPopulationQuery $query */
        return $this->service->population($query->id, $query->offset, $query->action);
    }
}
