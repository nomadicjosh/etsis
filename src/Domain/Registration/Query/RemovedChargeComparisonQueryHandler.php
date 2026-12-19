<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class RemovedChargeComparisonQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(RemovedChargeComparisonQuery|Query $query): array
    {
        /** @var RemovedChargeComparisonQuery $query */
        return $this->registration->compareRemovedCharges($query->student, $query->enrollment, $query->later);
    }
}
