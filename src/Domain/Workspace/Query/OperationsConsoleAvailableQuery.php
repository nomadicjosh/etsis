<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;

/** Whether the operations console is available to the signed-in staff member. */
final readonly class OperationsConsoleAvailableQuery implements Query
{
}
