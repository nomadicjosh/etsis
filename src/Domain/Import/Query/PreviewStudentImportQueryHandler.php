<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\StudentImportService;

final readonly class PreviewStudentImportQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentImportService $students,
    ) {
    }

    public function handle(PreviewStudentImportQuery|Query $query): array
    {
        /** @var PreviewStudentImportQuery $query */
        return $this->students->preview($query->request);
    }
}
