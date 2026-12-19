<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's waitlist registration updates. */
final readonly class RegistrationUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
