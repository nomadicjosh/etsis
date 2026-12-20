<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentCatalogQuery|Query $query): array
    {
        /** @var StudentCatalogQuery $m */
        $m = $query;
        return $this->service->view($m->student, $m->assignment);
    }
}
