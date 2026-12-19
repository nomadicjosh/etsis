<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadPolicyQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyQuery $query */
        $m = $query;
        return $this->policies->view($m->program);
    }
}
