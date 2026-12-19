<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistPlaceQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistPlaceQuery|Query $query): array
    {
        /** @var WaitlistPlaceQuery $query */
        return $this->waitlists->view(
            $query->student,
            $query->section,
            $query->staff,
        );
    }
}
