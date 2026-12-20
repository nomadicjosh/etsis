<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionScheduleReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionScheduleReviewQuery|Query $query): array
    {
        /** @var TuitionScheduleReviewQuery $query */
        return $this->service->reviewSchedule(
            $query->id,
            $query->version,
            $query->name,
            $query->currency,
            $query->income,
            $query->brackets,
            $query->reason,
        );
    }
}
