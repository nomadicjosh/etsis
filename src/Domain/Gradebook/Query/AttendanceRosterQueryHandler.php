<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class AttendanceRosterQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AttendanceRosterQuery|Query $query): array
    {
        /** @var AttendanceRosterQuery $query */
        $q = $query;
        return $this->gradebook->attendanceRoster($q->section, $q->heldOn, $q->search, $q->state, $q->after);
    }
}
