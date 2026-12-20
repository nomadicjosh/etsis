<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a tuition invoice; nothing is recorded. */
final readonly class TuitionInvoiceReviewQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public int $version,
        public array $lines,
        public string $dueOn,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
