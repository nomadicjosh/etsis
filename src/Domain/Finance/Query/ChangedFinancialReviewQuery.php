<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of this staff member's recorded finance decision; records nothing. */
final readonly class ChangedFinancialReviewQuery implements Query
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
