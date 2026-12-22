<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Deletes one of the signed-in staff member's import notices. */
final readonly class DeleteImportNoticeCommand implements Command
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
