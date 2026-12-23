<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed primary position change. */
final readonly class ConfirmPrimaryPositionCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $operation,
        public int $version,
        public ?EntityId $position,
        public ?int $positionVersion,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
