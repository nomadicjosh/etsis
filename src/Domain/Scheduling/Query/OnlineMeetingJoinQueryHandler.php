<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingJoin;

final readonly class OnlineMeetingJoinQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingJoin $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OnlineMeetingJoinQuery|Query $query): array
    {
        /** @var OnlineMeetingJoinQuery $query */
        $m = $query;
        return $this->service->open($m->term, $m->occurrence);
    }
}
