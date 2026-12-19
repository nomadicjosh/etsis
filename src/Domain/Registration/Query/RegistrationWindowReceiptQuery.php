<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A registration window publication receipt, optionally compared with the current window. */
final readonly class RegistrationWindowReceiptQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public EntityId $publication,
        public bool $compare = false,
    ) {
    }
}
