<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class ImportedCourseHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(ImportedCourseHistoryQuery|Query $query): array
    {
        /** @var ImportedCourseHistoryQuery $query */
        return $this->review->page($query->state, $query->job, $query->student, $query->after);
    }
}
