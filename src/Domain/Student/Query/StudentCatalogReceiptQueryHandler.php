<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentCatalogService;

final readonly class StudentCatalogReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentCatalogService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(StudentCatalogReceiptQuery|Query $query): ?array
    {
        /** @var StudentCatalogReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->student, $m->assignment, $m->operation);
    }
}
