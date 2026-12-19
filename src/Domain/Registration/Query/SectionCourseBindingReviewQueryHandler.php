<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionCourseBindingService;

final readonly class SectionCourseBindingReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionCourseBindingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SectionCourseBindingReviewQuery|Query $query): array
    {
        /** @var SectionCourseBindingReviewQuery $q */
        $q = $query;
        return $this->service->review($q->section, $q->version, $q->reason);
    }
}
