<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewReportDeliveryQueryHandler implements QueryHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ReviewReportDeliveryQuery|Query $query): array
    {
        /** @var ReviewReportDeliveryQuery $query */
        return $this->service->deliveryReview($query->id, $query->report);
    }
}
