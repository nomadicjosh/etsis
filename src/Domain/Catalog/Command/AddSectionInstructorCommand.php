<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add an additional instructor to a section against the reviewed instructor list. */
final readonly class AddSectionInstructorCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $user,
        public string $revision,
    ) {
    }
}
