<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionMeetingPlanService;

final readonly class SectionMeetingPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionMeetingPlanService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionMeetingPlanReviewQuery|Query $query): array
    {
        /** @var SectionMeetingPlanReviewQuery $q */
        $q = $query;
        return $this->service->review($q->section, $q->reason);
    }
}
