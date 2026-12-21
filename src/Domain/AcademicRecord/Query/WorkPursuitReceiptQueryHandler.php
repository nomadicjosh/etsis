<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitReceiptQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed>|null */
    public function handle(WorkPursuitReceiptQuery|Query $query): ?array
    {
        /** @var WorkPursuitReceiptQuery $query */
        $m = $query;
        return $this->service->receipt($m->student, $m->operation, credit: $m->credit, receiving: $m->receiving);
    }
}
