<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a term’s registration window history. */
final readonly class RegistrationWindowHistoryQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public ?string $cursor = null,
    ) {
    }
}
