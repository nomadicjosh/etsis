<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class RegistrationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(RegistrationReviewQuery|Query $query): array
    {
        /** @var RegistrationReviewQuery $query */
        return $this->registrations->review($query->selection, $query->byStaff);
    }
}
