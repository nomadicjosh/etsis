<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Swap the primary instructor with an additional instructor against the reviewed list. */
final readonly class MakeSectionInstructorPrimaryCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $user,
        public string $revision,
    ) {
    }
}
