<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit a reviewed transfer institution or external course label. */
final readonly class EditTransferLabelCommand implements Command
{
    public function __construct(
        public string $kind,
        public EntityId $id,
        public string $code,
        public string $title,
        public string $revision,
    ) {
    }
}
