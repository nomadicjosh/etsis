<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistPolicyReviewQuery|Query $query): array
    {
        /** @var WaitlistPolicyReviewQuery $query */
        return $this->waitlists->reviewPolicy(
            $query->section,
            $query->policy,
            $query->version,
            $query->reason,
        );
    }
}
