<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationSchedulePolicyService;

final readonly class RegistrationSchedulePolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationSchedulePolicyService $policies,
    ) {
    }

    public function handle(RegistrationSchedulePolicyQuery|Query $query): array
    {
        /** @var RegistrationSchedulePolicyQuery $query */
        return $this->policies->current();
    }
}
