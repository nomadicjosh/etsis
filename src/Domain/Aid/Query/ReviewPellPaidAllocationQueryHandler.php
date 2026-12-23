<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidAllocationService;

final readonly class ReviewPellPaidAllocationQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidAllocationService $service)
    {
    }

    public function handle(ReviewPellPaidAllocationQuery|Query $query): array
    {
        /** @var ReviewPellPaidAllocationQuery $q */
        $q = $query;
        return $this->service->review(
            $q->student,
            $q->year,
            $q->version,
            $q->input,
            $q->reason,
        );
    }
}
