<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashProgramReturnService;

final readonly class ReviewPellCashProgramReturnQueryHandler implements QueryHandler
{
    public function __construct(private PellCashProgramReturnService $service)
    {
    }

    public function handle(ReviewPellCashProgramReturnQuery|Query $query): array
    {
        /** @var ReviewPellCashProgramReturnQuery $m */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->awardVersion,
            $m->input,
            $m->reason
        );
    }
}
