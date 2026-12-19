<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadService;

final readonly class EnrollmentLoadPolicyChoicesQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadService $loads)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyChoicesQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyChoicesQuery $query */
        $m = $query;
        return $this->loads->policyChoices($m->student, $m->pursuit, $m->source, $m->cursor);
    }
}
