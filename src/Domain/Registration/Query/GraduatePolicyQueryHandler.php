<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** Read with the registration policy permission. */
final readonly class GraduatePolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(GraduatePolicyQuery|Query $query): array
    {
        /** @var GraduatePolicyQuery $query */
        return $this->policy->view();
    }
}
