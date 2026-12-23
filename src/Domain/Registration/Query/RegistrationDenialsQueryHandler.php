<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class RegistrationDenialsQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(RegistrationDenialsQuery|Query $query): array
    {
        /** @var RegistrationDenialsQuery $query */
        return $this->registrations->deniedRequests($query->student, $query->section, $query->byStaff);
    }
}
