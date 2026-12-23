<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellAwardService;

final readonly class ReviewPellAwardQueryHandler implements QueryHandler
{
    public function __construct(private PellAwardService $service)
    {
    }

    public function handle(ReviewPellAwardQuery|Query $query): array
    {
        /** @var ReviewPellAwardQuery $q */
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
