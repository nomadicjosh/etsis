<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentCatalogReviewQuery|Query $query): array
    {
        /** @var StudentCatalogReviewQuery $m */
        $m = $query;
        return $this->service->review($m->student, $m->assignment, $m->catalog, $m->version, $m->reason);
    }
}
