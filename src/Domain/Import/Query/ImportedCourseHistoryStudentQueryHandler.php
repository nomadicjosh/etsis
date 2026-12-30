<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class ImportedCourseHistoryStudentQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(ImportedCourseHistoryStudentQuery|Query $query): array
    {
        /** @var ImportedCourseHistoryStudentQuery $query */
        return $this->review->student($query->student, $query->job);
    }
}
