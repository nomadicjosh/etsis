<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** The review only issues a proof for this actor; publishing re-checks every fact. */
final readonly class GraduatePolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(GraduatePolicyReviewQuery|Query $query): array
    {
        /** @var GraduatePolicyReviewQuery $query */
        return $this->policy->review($query->rules, $query->version, $query->reason);
    }
}
