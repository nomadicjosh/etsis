<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistRemovalReceiptQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistRemovalReceiptQuery|Query $query): array
    {
        /** @var WaitlistRemovalReceiptQuery $query */
        return $this->waitlists->staffRemovalReceipt(
            $query->section,
            $query->operation,
        );
    }
}
