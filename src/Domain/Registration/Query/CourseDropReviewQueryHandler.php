<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class CourseDropReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(CourseDropReviewQuery|Query $query): array
    {
        /** @var CourseDropReviewQuery $query */
        return $this->registration->reviewDrop($query->student, $query->section, $query->enrollment);
    }
}
