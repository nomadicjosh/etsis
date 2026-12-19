<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\EnrollmentHistoryService;

final readonly class StudentEnrollmentHistoryQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentHistoryService $history)
    {
    }

    /** @return array<string, mixed> */
    public function handle(StudentEnrollmentHistoryQuery|Query $query): array
    {
        /** @var StudentEnrollmentHistoryQuery $query */
        $m = $query;
        return $this->history->student($m->student, $m->after, $m->enrollment);
    }
}
