<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed primary position schedule. */
final readonly class ConfirmPrimaryPositionScheduleCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $operation,
        public int $version,
        public string $action,
        public ?EntityId $position,
        public ?int $positionVersion,
        public ?string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
