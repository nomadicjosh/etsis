<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadPolicyHistoryQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyHistoryQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyHistoryQuery $query */
        $m = $query;
        return $this->policies->timeline($m->program, $m->cursor);
    }
}
