<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed course drop under the operation the reviewer was given. */
final readonly class DropCourseCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public int $version,
        public EntityId $operation,
        public string $revision,
        public string $effectiveOn,
    ) {
    }
}
