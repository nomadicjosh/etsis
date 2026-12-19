<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentUpdatesService;

/** The service authorizes the owner and verifies the notice against its enrollment decision. */
final readonly class EnrollmentUpdateQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentUpdatesService $updates)
    {
    }

    public function handle(EnrollmentUpdateQuery|Query $query): array
    {
        /** @var EnrollmentUpdateQuery $query */
        return $this->updates->notice($query->notice);
    }
}
