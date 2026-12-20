<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class StudentProgramAssignmentReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(StudentProgramAssignmentReceiptQuery|Query $query): ?array
    {
        /** @var StudentProgramAssignmentReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->student, $m->operation);
    }
}
