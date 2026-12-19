<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionMeetingPlanService;

final readonly class SectionMeetingPlanReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SectionMeetingPlanService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionMeetingPlanReceiptQuery|Query $query): array
    {
        /** @var SectionMeetingPlanReceiptQuery $q */
        $q = $query;
        return $this->service->published($q->section, $q->token);
    }
}
