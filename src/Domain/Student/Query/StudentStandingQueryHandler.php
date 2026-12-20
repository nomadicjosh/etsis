<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StudentStandingQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentStandingQuery|Query $query): array
    {
        /** @var StudentStandingQuery $m */
        $m = $query;
        return $this->service->view($m->student, $m->pursuit);
    }
}
