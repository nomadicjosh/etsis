<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedStudentReview;

final readonly class ImportedStudentRecordQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedStudentReview $review,
    ) {
    }

    public function handle(ImportedStudentRecordQuery|Query $query): array
    {
        /** @var ImportedStudentRecordQuery $query */
        return $this->review->record($query->id);
    }
}
