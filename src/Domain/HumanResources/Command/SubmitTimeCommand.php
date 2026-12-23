<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Submit worked time under a caller-chosen operation. */
final readonly class SubmitTimeCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public EntityId $operation,
        public ?EntityId $position,
        public ?int $positionVersion,
    ) {
    }
}
