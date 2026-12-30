<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedOpeningBalanceReview;

final readonly class ImportedOpeningBalanceStudentQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedOpeningBalanceReview $review,
    ) {
    }

    public function handle(ImportedOpeningBalanceStudentQuery|Query $query): array
    {
        /** @var ImportedOpeningBalanceStudentQuery $query */
        return $this->review->student($query->student, $query->job);
    }
}
