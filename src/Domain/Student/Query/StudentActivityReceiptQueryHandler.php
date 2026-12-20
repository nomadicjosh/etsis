<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentActivityService;

final readonly class StudentActivityReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentActivityService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(StudentActivityReceiptQuery|Query $query): ?array
    {
        /** @var StudentActivityReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->student, $m->operation);
    }
}
