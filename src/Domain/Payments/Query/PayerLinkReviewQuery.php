<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed payer link replacement or revocation; nothing is recorded. */
final readonly class PayerLinkReviewQuery implements Query
{
    public function __construct(
        public EntityId $account,
        public int $version,
        public string $action,
    ) {
    }
}
