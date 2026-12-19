<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class OwnWaitlistRequestQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(OwnWaitlistRequestQuery|Query $query): array
    {
        /** @var OwnWaitlistRequestQuery $query */
        return $this->waitlists->ownerRequest(
            $query->student,
            $query->entry,
        );
    }
}
