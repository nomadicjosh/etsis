<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Saves a program's component selection policy at the expected revision. */
final readonly class SaveProgramSpecializationPolicyCommand implements Command
{
    public function __construct(
        public EntityId $program,
        public int $revision,
        public int $minimum,
        public ?int $maximum,
        public string $componentSharing,
        public array $kindLimits,
        public array $componentExclusions,
    ) {
    }
}
