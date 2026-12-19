<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class RegistrationPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(RegistrationPlanReviewQuery|Query $query): array
    {
        /** @var RegistrationPlanReviewQuery $query */
        return $this->registrations->reviewPlan($query->selection, $query->byStaff);
    }
}
