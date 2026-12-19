<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistQueueQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistQueueQuery|Query $query): array
    {
        /** @var WaitlistQueueQuery $query */
        return $this->waitlists->listing(
            $query->section,
            $query->after,
        );
    }
}
