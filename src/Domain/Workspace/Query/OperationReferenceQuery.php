<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A fresh retry reference for a staff operation; grants no authority. */
final readonly class OperationReferenceQuery implements Query
{
}
