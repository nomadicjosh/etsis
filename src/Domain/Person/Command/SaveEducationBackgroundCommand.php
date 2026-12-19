<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Replace the institutions attended, as the owner or as authorized staff. */
final readonly class SaveEducationBackgroundCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public array $entries,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $staffPerson = null,
        public ?EntityId $expectedOwner = null,
    ) {
    }
}
