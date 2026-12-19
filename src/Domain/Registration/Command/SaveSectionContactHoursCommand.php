<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a section's weekly contact minutes; null clears the draft. */
final readonly class SaveSectionContactHoursCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public ?int $minutes,
        public int $version,
    ) {
    }
}
