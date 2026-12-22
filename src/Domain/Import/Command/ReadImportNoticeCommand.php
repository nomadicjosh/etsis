<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Marks one of the signed-in staff member's import notices read. */
final readonly class ReadImportNoticeCommand implements Command
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
