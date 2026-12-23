<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class ReviewPellCashOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(ReviewPellCashOutcomeQuery|Query $query): array
    {
        /** @var ReviewPellCashOutcomeQuery $m */
        $m = $query;
        return $this->service->reviewOutcome(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->action,
            $m->reason
        );
    }
}
