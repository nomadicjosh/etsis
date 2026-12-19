<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RegisteredCreditService;

final readonly class RegisteredCreditReviewQueryHandler implements QueryHandler
{
    public function __construct(private RegisteredCreditService $credits)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RegisteredCreditReviewQuery|Query $query): array
    {
        /** @var RegisteredCreditReviewQuery $query */
        $m = $query;
        return $this->credits->review(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->expectedVersion,
            $m->expectedPosition,
            $m->registeredMilli,
            $m->reason,
            $m->acknowledged,
        );
    }
}
