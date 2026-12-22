<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportRequestReceiptQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ReportRequestReceiptQuery|Query $query): array
    {
        /** @var ReportRequestReceiptQuery $query */
        return $this->service->receipt($query->id, $query->operation);
    }
}
