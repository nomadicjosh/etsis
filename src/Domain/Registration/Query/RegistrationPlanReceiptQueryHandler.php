<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class RegistrationPlanReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(RegistrationPlanReceiptQuery|Query $query): array
    {
        /** @var RegistrationPlanReceiptQuery $query */
        return $query->byStaff
        ? $this->registrations->staffPlanReceipt($query->student, $query->operation)
        : $this->registrations->ownerPlanReceipt($query->student, $query->operation);
    }
}
