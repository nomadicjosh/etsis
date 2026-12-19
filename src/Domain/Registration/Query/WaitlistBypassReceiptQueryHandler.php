<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistBypassService;

final readonly class WaitlistBypassReceiptQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistBypassService $bypasses)
    {
    }

    public function handle(WaitlistBypassReceiptQuery|Query $query): array
    {
        /** @var WaitlistBypassReceiptQuery $query */
        return $this->bypasses->receipt(
            $query->section,
            $query->operation,
        );
    }
}
