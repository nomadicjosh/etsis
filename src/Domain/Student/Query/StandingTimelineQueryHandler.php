<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingTimelineQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingTimelineQuery|Query $query): array
    {
        /** @var StandingTimelineQuery $m */
        $m = $query;
        return $this->service->timeline($m->student, $m->pursuit, $m->cursor);
    }
}
