<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\ImportedOpeningBalanceReview;

final readonly class ImportedOpeningBalancesQueryHandler implements QueryHandler
{
    public function __construct(
        private ImportedOpeningBalanceReview $review,
    ) {
    }

    public function handle(ImportedOpeningBalancesQuery|Query $query): array
    {
        /** @var ImportedOpeningBalancesQuery $query */
        return $this->review->page($query->state, $query->job, $query->student, $query->after);
    }
}
