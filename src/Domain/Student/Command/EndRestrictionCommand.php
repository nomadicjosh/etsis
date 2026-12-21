<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Changes a hold’s end date at the reviewed revision. */
final readonly class EndRestrictionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public DateTimeImmutable $endsOn,
        public string $revision,
        public EntityId $operation,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
