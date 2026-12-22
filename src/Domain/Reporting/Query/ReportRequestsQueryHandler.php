<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportRequestsQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ReportRequestsQuery|Query $query): array
    {
        /** @var ReportRequestsQuery $query */
        return $this->service->page($query->queue, $query->status, $query->after);
    }
}
