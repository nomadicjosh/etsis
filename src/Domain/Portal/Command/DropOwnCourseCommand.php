<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm the signed-in student's reviewed drop; staff permissions cannot select another student here. */
final readonly class DropOwnCourseCommand implements Command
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
