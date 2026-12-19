<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class EnrollmentUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentUpdatesService $updates)
    {
    }

    public function handle(EnrollmentUpdatesQuery|Query $query): array
    {
        /** @var EnrollmentUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
