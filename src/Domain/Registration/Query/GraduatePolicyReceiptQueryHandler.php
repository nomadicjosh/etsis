<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** Returns only the actor's own publication after verifying the stream head. */
final readonly class GraduatePolicyReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(GraduatePolicyReceiptQuery|Query $query): ?array
    {
        /** @var GraduatePolicyReceiptQuery $query */
        return $this->policy->receipt($query->publication);
    }
}
