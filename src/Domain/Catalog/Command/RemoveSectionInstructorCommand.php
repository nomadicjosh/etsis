<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** End an additional instructor's assignment against the reviewed instructor list. */
final readonly class RemoveSectionInstructorCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $user,
        public string $revision,
    ) {
    }
}
