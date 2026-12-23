<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnCodService;

final readonly class ReviewPellReturnCodQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnCodService $service)
    {
    }

    public function handle(ReviewPellReturnCodQuery|Query $query): array
    {
        /** @var ReviewPellReturnCodQuery $m */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->year,
            $m->payment,
            $m->version,
            $m->accountVersion,
            $m->awardVersion,
            $m->input,
            $m->reason
        );
    }
}
