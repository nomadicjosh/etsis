<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingPolicies;

final readonly class OnlineMeetingSectionQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingPolicies $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OnlineMeetingSectionQuery|Query $query): array
    {
        /** @var OnlineMeetingSectionQuery $query */
        $m = $query;
        return $this->service->view($m->section, $m->after);
    }
}
