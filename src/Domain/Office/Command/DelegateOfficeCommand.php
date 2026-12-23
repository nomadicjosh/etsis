<?php

declare(strict_types=1);

namespace Domain\Office\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Save one user's delegation to an office. */
final readonly class DelegateOfficeCommand implements Command
{
    public function __construct(
        public EntityId $office,
        public EntityId $user,
        public DateTimeImmutable $startsOn,
        public bool $active,
        public int $revision,
        public ?DateTimeImmutable $endsOn = null,
    ) {
    }
}
