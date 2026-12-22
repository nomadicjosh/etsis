<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancels one of the signed-in staff member's import jobs. */
final readonly class CancelImportJobCommand implements Command
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
