<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class ReviewPellOverpaymentQueryHandler implements QueryHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(ReviewPellOverpaymentQuery|Query $query): array
    {
        /** @var ReviewPellOverpaymentQuery $q */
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
