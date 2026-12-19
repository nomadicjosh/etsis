<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class ScheduleReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(ScheduleReviewQuery|Query $query): array
    {
        /** @var ScheduleReviewQuery $query */
        return $this->registration->reviewSchedule($query->student, $query->section);
    }
}
