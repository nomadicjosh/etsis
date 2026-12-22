<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CreatedReportRequestQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(CreatedReportRequestQuery|Query $query): array
    {
        /** @var CreatedReportRequestQuery $query */
        return $this->service->created($query->id, $query->brief);
    }
}
