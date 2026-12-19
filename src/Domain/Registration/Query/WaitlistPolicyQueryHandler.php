<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistPolicyQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistPolicyQuery|Query $query): array
    {
        /** @var WaitlistPolicyQuery $query */
        return $this->waitlists->policy(
            $query->section,
        );
    }
}
