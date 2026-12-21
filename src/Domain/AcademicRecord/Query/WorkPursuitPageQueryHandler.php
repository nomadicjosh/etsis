<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitPageQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkPursuitPageQuery|Query $query): array
    {
        /** @var WorkPursuitPageQuery $query */
        $m = $query;
        return $this->service->page($m->student, $m->after, $m->assignment);
    }
}
