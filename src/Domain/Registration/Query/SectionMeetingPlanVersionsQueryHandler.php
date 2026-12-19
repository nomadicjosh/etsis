<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionMeetingPlanService;

final readonly class SectionMeetingPlanVersionsQueryHandler implements QueryHandler
{
    public function __construct(private SectionMeetingPlanService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionMeetingPlanVersionsQuery|Query $query): array
    {
        /** @var SectionMeetingPlanVersionsQuery $q */
        $q = $query;
        return $this->service->versions($q->section, $q->cursor);
    }
}
