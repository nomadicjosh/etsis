<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionSchedulesQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionSchedulesQuery|Query $query): array
    {
        /** @var TuitionSchedulesQuery $query */
        return $this->service->schedules($query->after);
    }
}
