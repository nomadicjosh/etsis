<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of the signed-in staff member's import notices. */
final readonly class ImportNoticesQuery implements Query
{
    public function __construct(
        public bool $unread,
        public ?EntityId $after = null,
    ) {
    }
}
