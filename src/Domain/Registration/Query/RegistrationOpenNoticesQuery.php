<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in owner’s registration-open notices. */
final readonly class RegistrationOpenNoticesQuery implements Query
{
    public function __construct(
        public bool $unreadOnly = true,
        public ?string $afterAt = null,
        public ?EntityId $after = null,
    ) {
    }
}
