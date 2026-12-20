<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a refund case decision; nothing is recorded. */
final readonly class RefundCaseReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        public array $lines,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
