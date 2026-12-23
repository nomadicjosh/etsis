<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingReconciliation;

final readonly class ReviewOnlineMeetingResolutionQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingReconciliation $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewOnlineMeetingResolutionQuery|Query $query): array
    {
        /** @var ReviewOnlineMeetingResolutionQuery $query */
        $m = $query;
        return $this->service->review($m->occurrence, $m->version, $m->action, $m->reference, $m->attest, $m->reason);
    }
}
