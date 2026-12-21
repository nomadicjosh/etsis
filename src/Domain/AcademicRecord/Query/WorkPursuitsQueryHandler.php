<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class WorkPursuitsQueryHandler implements QueryHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(WorkPursuitsQuery|Query $query): array
    {
        /** @var WorkPursuitsQuery $query */
        $m = $query;
        return $this->service->pursuits($m->student, $m->after);
    }
}
