<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\SectionEnrollmentReviewService;

final readonly class SectionEnrollmentReviewQueryHandler implements QueryHandler
{
    public function __construct(private SectionEnrollmentReviewService $sections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SectionEnrollmentReviewQuery|Query $query): array
    {
        /** @var SectionEnrollmentReviewQuery $query */
        $m = $query;
        return $this->sections->page($m->state, $m->search, $m->includeInactive, $m->term, $m->after);
    }
}
