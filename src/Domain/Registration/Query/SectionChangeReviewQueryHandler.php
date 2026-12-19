<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionChangeService;

final readonly class SectionChangeReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionChangeService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionChangeReviewQuery|Query $query): array
    {
        /** @var SectionChangeReviewQuery $q */
        $q = $query;
        return $this->service->review($q->selection, $q->byStaff);
    }
}
