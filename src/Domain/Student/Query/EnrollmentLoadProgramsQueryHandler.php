<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadProgramsQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadProgramsQuery|Query $query): array
    {
        /** @var EnrollmentLoadProgramsQuery $query */
        $m = $query;
        return $this->policies->programs($m->search, $m->after);
    }
}
