<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads an audited aid package receipt. */
final readonly class AidPackageReceiptQuery implements Query
{
    public function __construct(
        public EntityId $account,
        public EntityId $operation,
        public string $mode,
        public bool $compare,
    ) {
    }
}
