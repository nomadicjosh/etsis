<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingPolicies;

final readonly class ReviewOnlineMeetingPolicyQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingPolicies $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewOnlineMeetingPolicyQuery|Query $query): array
    {
        /** @var ReviewOnlineMeetingPolicyQuery $query */
        $m = $query;
        return $this->service->review($m->section, $m->version, $m->enabled, $m->connection, $m->reason);
    }
}
