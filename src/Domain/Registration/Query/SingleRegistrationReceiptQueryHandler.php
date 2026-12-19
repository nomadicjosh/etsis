<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class SingleRegistrationReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(SingleRegistrationReceiptQuery|Query $query): array
    {
        /** @var SingleRegistrationReceiptQuery $query */
        return $query->byStaff
        ? $this->registrations->staffSingleReceipt($query->student, $query->operation)
        : $this->registrations->ownerReceipt($query->student, $query->operation);
    }
}
