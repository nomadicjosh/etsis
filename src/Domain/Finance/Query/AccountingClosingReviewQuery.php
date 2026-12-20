<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review of closing or reopening a period; records nothing. */
final readonly class AccountingClosingReviewQuery implements Query
{
    public function __construct(
        public EntityId $period,
        public bool $reopen,
        #[\SensitiveParameter] public ?string $reconciliation,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
