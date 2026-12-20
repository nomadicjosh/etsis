<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentProgramStatusService;

final readonly class StudentProgramStatusReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentProgramStatusService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(StudentProgramStatusReceiptQuery|Query $query): ?array
    {
        /** @var StudentProgramStatusReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->student, $m->assignment, $m->operation);
    }
}
