<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistRequestReceiptQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistRequestReceiptQuery|Query $query): array
    {
        /** @var WaitlistRequestReceiptQuery $query */
        return $this->waitlists->requestReceipt(
            $query->student,
            $query->section,
            $query->operation,
            $query->staff,
        );
    }
}
