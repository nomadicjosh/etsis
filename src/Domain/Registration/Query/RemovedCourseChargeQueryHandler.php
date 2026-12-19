<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class RemovedCourseChargeQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(RemovedCourseChargeQuery|Query $query): array
    {
        /** @var RemovedCourseChargeQuery $query */
        return $this->registration->removedCourseCharge($query->student, $query->enrollment);
    }
}
