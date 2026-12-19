<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistRequestReceiptByReferenceQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistRequestReceiptByReferenceQuery|Query $query): array
    {
        /** @var WaitlistRequestReceiptByReferenceQuery $query */
        return $this->waitlists->requestReceiptByReference(
            $query->student,
            $query->operation,
            $query->staff,
        );
    }
}
