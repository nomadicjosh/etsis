<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a recorded finance decision (an audited read). */
final readonly class FinancialReviewChangeReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $note,
        public array $postings = [],
    ) {
    }
}
