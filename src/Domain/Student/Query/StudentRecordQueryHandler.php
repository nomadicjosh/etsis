<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentRecordService;

final readonly class StudentRecordQueryHandler implements QueryHandler
{
    public function __construct(private StudentRecordService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentRecordQuery|Query $query): array
    {
        /** @var StudentRecordQuery $m */
        $m = $query;
        return $this->service->view($m->student);
    }
}
