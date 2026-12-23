<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingHosts;

final readonly class ReviewOnlineMeetingHostQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingHosts $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewOnlineMeetingHostQuery|Query $query): array
    {
        /** @var ReviewOnlineMeetingHostQuery $query */
        $m = $query;
        return $this->service->review($m->person, $m->connection, $m->version, $m->host, $m->enabled, $m->reason);
    }
}
