<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistBypassService;

final readonly class WaitlistBypassReviewQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistBypassService $bypasses)
    {
    }

    public function handle(WaitlistBypassReviewQuery|Query $query): array
    {
        /** @var WaitlistBypassReviewQuery $query */
        return $this->bypasses->review(
            $query->student,
            $query->section,
            $query->entry,
            $query->reason,
        );
    }
}
