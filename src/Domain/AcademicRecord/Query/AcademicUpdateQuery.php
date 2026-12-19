<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's academic notifications with its current academic record. */
final readonly class AcademicUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
