<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentUpdatesService;

/** The service authorizes the owner and reads the outcome from the enrollment's verified history. */
final readonly class EnrollmentOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentUpdatesService $updates)
    {
    }

    public function handle(EnrollmentOutcomeQuery|Query $query): array
    {
        /** @var EnrollmentOutcomeQuery $query */
        return $this->updates->ownerOutcome($query->student, $query->enrollment);
    }
}
