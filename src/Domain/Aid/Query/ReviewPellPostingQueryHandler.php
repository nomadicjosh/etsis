<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class ReviewPellPostingQueryHandler implements QueryHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(ReviewPellPostingQuery|Query $query): array
    {
        /** @var ReviewPellPostingQuery $q */
        $q = $query;
        return $this->service->review(
            $q->student,
            $q->year,
            $q->version,
            $q->accountVersion,
            $q->input,
            $q->reason,
        );
    }
}
