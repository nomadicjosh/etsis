<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistBypassService;

final readonly class WaitlistBypassHistoryQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistBypassService $bypasses)
    {
    }

    public function handle(WaitlistBypassHistoryQuery|Query $query): array
    {
        /** @var WaitlistBypassHistoryQuery $query */
        return $this->bypasses->history(
            $query->section,
            $query->before,
            $query->through,
        );
    }
}
