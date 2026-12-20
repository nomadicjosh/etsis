<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationReceiptQuery|Query $query): ?array
    {
        /** @var StudentSpecializationReceiptQuery $query */
        return $this->service->receipt($query->student, $query->assignment, $query->operation);
    }
}
