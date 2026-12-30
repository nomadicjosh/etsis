<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedCourseHistoryReview;

final readonly class ImportedCourseworkQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedCourseHistoryReview $review,
    ) {
    }

    public function handle(ImportedCourseworkQuery|Query $query): array
    {
        /** @var ImportedCourseworkQuery $query */
        return $this->review->credit($query->record);
    }
}
