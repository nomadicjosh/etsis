<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistPolicyConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistPolicyConfirmationQuery|Query $query): array
    {
        /** @var WaitlistPolicyConfirmationQuery $query */
        return $this->waitlists->policyConfirmation(
            $query->section,
            $query->operation,
            $query->policy,
            $query->version,
            $query->reason,
            $query->reviewToken,
        );
    }
}
