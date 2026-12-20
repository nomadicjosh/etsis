<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentActivityService;

final readonly class StudentActivityHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentActivityService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentActivityHistoryQuery|Query $query): array
    {
        /** @var StudentActivityHistoryQuery $m */
        $m = $query;
        return $this->service->history($m->student, $m->cursor);
    }
}
