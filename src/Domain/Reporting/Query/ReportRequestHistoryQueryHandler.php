<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportRequestHistoryQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ReportRequestHistoryQuery|Query $query): array
    {
        /** @var ReportRequestHistoryQuery $query */
        return $this->service->history($query->id, $query->afterVersion);
    }
}
