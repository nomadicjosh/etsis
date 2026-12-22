<?php

declare(strict_types=1);

namespace Domain\Access\Command;

use Codefy\CommandBus\Command;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;

final readonly class ChangeAccessGrantCommand implements Command
{
    public function __construct(
        public GrantKind $kind,
        public EntityId $subject,
        public EntityId $target,
        public bool $grant,
    ) {
    }
}
