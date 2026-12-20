<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogChoicesQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentCatalogChoicesQuery|Query $query): array
    {
        /** @var StudentCatalogChoicesQuery $m */
        $m = $query;
        return $this->service->choices($m->student, $m->assignment, $m->after);
    }
}
