<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class ReviewPellRecipientCashQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(ReviewPellRecipientCashQuery|Query $query): array
    {
        /** @var ReviewPellRecipientCashQuery $m */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->year,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason
        );
    }
}
