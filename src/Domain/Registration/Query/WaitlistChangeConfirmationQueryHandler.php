<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Waitlist\WaitlistService;

final readonly class WaitlistChangeConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private WaitlistService $waitlists)
    {
    }

    public function handle(WaitlistChangeConfirmationQuery|Query $query): array
    {
        /** @var WaitlistChangeConfirmationQuery $query */
        return $this->waitlists->confirmation(
            $query->student,
            $query->section,
            $query->operation,
            $query->action,
            $query->staff,
            $query->revision,
            $query->reviewToken,
            $query->reason,
            $query->creditsMilli,
        );
    }
}
