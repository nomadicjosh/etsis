<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's academic standing notifications. */
final readonly class StandingUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
