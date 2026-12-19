<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistChangeReviewQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistChangeReviewQuery|Query $query): array
    {
        /** @var WaitlistChangeReviewQuery $query */
        return $this->waitlists->review(
            $query->student,
            $query->section,
            $query->action,
            $query->staff,
            $query->entry,
            $query->reason,
            $query->creditsMilli,
        );
    }
}
