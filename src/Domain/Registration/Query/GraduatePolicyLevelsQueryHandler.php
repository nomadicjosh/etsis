<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** Read with the registration policy permission. */
final readonly class GraduatePolicyLevelsQueryHandler implements QueryHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(GraduatePolicyLevelsQuery|Query $query): array
    {
        /** @var GraduatePolicyLevelsQuery $query */
        return $this->policy->levelChoices($query->search, $query->after);
    }
}
