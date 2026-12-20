<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentCatalogHistoryQuery|Query $query): array
    {
        /** @var StudentCatalogHistoryQuery $m */
        $m = $query;
        return $this->service->history($m->student, $m->assignment, $m->cursor, $m->after);
    }
}
