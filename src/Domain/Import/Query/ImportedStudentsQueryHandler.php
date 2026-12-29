<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedStudentReview;

final readonly class ImportedStudentsQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedStudentReview $review,
    ) {
    }

    public function handle(ImportedStudentsQuery|Query $query): array
    {
        /** @var ImportedStudentsQuery $query */
        return $this->review->page($query->state, $query->job, $query->after);
    }
}
