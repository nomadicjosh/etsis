<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SelectReportStudentsQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(SelectReportStudentsQuery|Query $query): array
    {
        /** @var SelectReportStudentsQuery $query */
        return $this->service->selectStudents($query->id, $query->students, $query->version, $query->action);
    }
}
