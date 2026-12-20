<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentActivityService;

final readonly class StudentActivityDecisionQueryHandler implements QueryHandler
{
    public function __construct(private StudentActivityService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentActivityDecisionQuery|Query $query): array
    {
        /** @var StudentActivityDecisionQuery $m */
        $m = $query;
        return $this->service->committed($m->student, $m->token);
    }
}
