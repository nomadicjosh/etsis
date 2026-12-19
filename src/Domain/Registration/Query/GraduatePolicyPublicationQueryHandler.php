<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** Repeats the publish proof and replay checks and records nothing. */
final readonly class GraduatePolicyPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(GraduatePolicyPublicationQuery|Query $query): array
    {
        /** @var GraduatePolicyPublicationQuery $query */
        return $this->policy->publication(
            $query->publication,
            $query->rules,
            $query->version,
            $query->reason,
            $query->token,
        );
    }
}
