<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashRestorationService;

final readonly class ReviewPellCashRecoveryQueryHandler implements QueryHandler
{
    public function __construct(private PellCashRestorationService $service)
    {
    }

    public function handle(ReviewPellCashRecoveryQuery|Query $query): array
    {
        /** @var ReviewPellCashRecoveryQuery $m */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason,
            $m->kind
        );
    }
}
