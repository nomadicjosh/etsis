<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyReviewQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyReviewQuery $query */
        $m = $query;
        return $this->policies->review($m->program, $m->definition, $m->revision, $m->reason);
    }
}
