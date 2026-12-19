<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class EnrollmentLoadPolicyPublicationQueryHandler implements QueryHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    /** @return array<string, mixed> */
    public function handle(EnrollmentLoadPolicyPublicationQuery|Query $query): array
    {
        /** @var EnrollmentLoadPolicyPublicationQuery $query */
        $m = $query;
        return $this->policies->publication(
            $m->program,
            $m->operation,
            $m->definition,
            $m->revision,
            $m->reason,
            $m->token,
        );
    }
}
