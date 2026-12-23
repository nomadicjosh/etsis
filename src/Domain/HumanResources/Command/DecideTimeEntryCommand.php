<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Approve or reject submitted time. */
final readonly class DecideTimeEntryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public bool $approve,
        public int $version,
        public ?string $reviewRevision,
        #[\SensitiveParameter] public ?string $reason,
    ) {
    }
}
