<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads an audited fund publication receipt. */
final readonly class AidPublicationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
