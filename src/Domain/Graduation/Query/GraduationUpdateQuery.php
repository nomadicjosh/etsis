<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's graduation notifications. */
final readonly class GraduationUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
