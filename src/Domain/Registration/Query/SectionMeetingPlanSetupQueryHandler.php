<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionMeetingPlanService;

final readonly class SectionMeetingPlanSetupQueryHandler implements QueryHandler
{
    public function __construct(private SectionMeetingPlanService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionMeetingPlanSetupQuery|Query $query): array
    {
        /** @var SectionMeetingPlanSetupQuery $q */
        $q = $query;
        return $this->service->setup($q->section);
    }
}
