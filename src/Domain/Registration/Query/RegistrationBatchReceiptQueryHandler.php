<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class RegistrationBatchReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(RegistrationBatchReceiptQuery|Query $query): array
    {
        /** @var RegistrationBatchReceiptQuery $query */
        return $this->registrations->receipt($query->operation);
    }
}
