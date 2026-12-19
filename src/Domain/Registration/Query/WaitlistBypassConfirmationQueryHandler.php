<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistBypass;
use Domain\Registration\Waitlist\WaitlistBypassService;

final readonly class WaitlistBypassConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistBypassService $bypasses)
    {
    }

    public function handle(WaitlistBypassConfirmationQuery|Query $query): array
    {
        /** @var WaitlistBypassConfirmationQuery $query */
        return $this->bypasses->confirmation(
            new WaitlistBypass(
                $query->section,
                $query->student,
                $query->person,
                $query->entry,
                $query->operation,
                $query->version,
                $query->assessmentRevision,
                $query->reason,
                $query->reviewToken,
            ),
        );
    }
}
