<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentPrimaryProgramService;

final readonly class StudentPrimaryProgramReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentPrimaryProgramService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(StudentPrimaryProgramReceiptQuery|Query $query): ?array
    {
        /** @var StudentPrimaryProgramReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->student, $m->operation);
    }
}
