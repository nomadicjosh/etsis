<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidRevisionService;

final readonly class ReviewPellPaidRevisionQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidRevisionService $service)
    {
    }

    public function handle(ReviewPellPaidRevisionQuery|Query $query): array
    {
        /** @var ReviewPellPaidRevisionQuery $q */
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
