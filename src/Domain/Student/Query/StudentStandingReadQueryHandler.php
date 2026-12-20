<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StudentStandingReadQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentStandingReadQuery|Query $query): array
    {
        /** @var StudentStandingReadQuery $m */
        $m = $query;
        return $this->service->read($m->student, $m->pursuit, advisor: $m->advisor);
    }
}
