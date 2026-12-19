<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistPolicyReceiptQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistPolicyReceiptQuery|Query $query): array
    {
        /** @var WaitlistPolicyReceiptQuery $query */
        return $this->waitlists->policyReceipt(
            $query->section,
            $query->operation,
        );
    }
}
