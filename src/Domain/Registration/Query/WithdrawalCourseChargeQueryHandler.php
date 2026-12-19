<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class WithdrawalCourseChargeQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(WithdrawalCourseChargeQuery|Query $query): array
    {
        /** @var WithdrawalCourseChargeQuery $query */
        return $this->registration->withdrawalCourseCharge($query->student, $query->enrollment, $query->sequence);
    }
}
