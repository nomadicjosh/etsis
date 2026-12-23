<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnBankService;

final readonly class ReviewPellReturnBankQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnBankService $service)
    {
    }

    public function handle(ReviewPellReturnBankQuery|Query $query): array
    {
        /** @var ReviewPellReturnBankQuery $m */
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
