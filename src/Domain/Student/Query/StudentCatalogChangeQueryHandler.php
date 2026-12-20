<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogChangeQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentCatalogChangeQuery|Query $query): array
    {
        /** @var StudentCatalogChangeQuery $m */
        $m = $query;
        return $this->service->committed(
            $m->student,
            $m->assignment,
            $m->catalog,
            $m->operation,
            $m->version,
            $m->reason,
            $m->reviewToken,
        );
    }
}
