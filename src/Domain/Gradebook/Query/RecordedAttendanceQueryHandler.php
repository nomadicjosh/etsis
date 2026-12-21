<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class RecordedAttendanceQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedAttendanceQuery|Query $query): array
    {
        /** @var RecordedAttendanceQuery $query */
        $q = $query;
        return $this->gradebook->recordedAttendance($q->student, $q->section, $q->heldOn, $q->status, $q->enrollment);
    }
}
