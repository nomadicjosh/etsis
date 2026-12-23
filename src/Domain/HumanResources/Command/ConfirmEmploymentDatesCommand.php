<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed employment period change. */
final readonly class ConfirmEmploymentDatesCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $period,
        public int $version,
        public string $from,
        public ?string $through,
        public bool $voided,
        #[\SensitiveParameter] public string $reason,
        public string $positionRevision,
    ) {
    }
}
