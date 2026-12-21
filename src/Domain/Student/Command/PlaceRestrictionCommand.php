<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;

/** Places a hold under the caller’s operation id. */
final readonly class PlaceRestrictionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $person,
        public string $code,
        public int $severity,
        public DateRange $dates,
        public bool $blocksStaff,
        #[\SensitiveParameter] public string $note,
        public ?EntityId $office = null,
    ) {
    }
}
