<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in owner's current record of one institutional credit, never a removed attempt. */
final readonly class AcademicOwnerRecordQuery implements Query
{
    public function __construct(public EntityId $credit)
    {
    }
}
