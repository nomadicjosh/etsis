<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\CourseAuditingPolicyService;

final readonly class CourseAuditingPolicyQueryHandler implements QueryHandler
{
    public function __construct(private CourseAuditingPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CourseAuditingPolicyQuery|Query $query): array
    {
        /** @var CourseAuditingPolicyQuery $q */
        $q = $query;
        return $this->service->current($q->section);
    }
}
