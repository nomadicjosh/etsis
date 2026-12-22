<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RunRelationalReportQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(RunRelationalReportQuery|Query $query): array
    {
        /** @var RunRelationalReportQuery $query */
        return $this->service->run($query->id, $query->offset);
    }
}
