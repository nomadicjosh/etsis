<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add an external course under a caller-generated identifier. */
final readonly class AddExternalCourseCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $institution,
        public string $code,
        public string $title,
    ) {
    }
}
