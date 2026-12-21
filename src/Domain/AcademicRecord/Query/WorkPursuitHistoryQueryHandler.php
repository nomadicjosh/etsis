<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitHistoryQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkPursuitHistoryQuery|Query $query): array
    {
        /** @var WorkPursuitHistoryQuery $query */
        $m = $query;
        return $this->service->history($m->student, $m->credit, $m->cursor);
    }
}
