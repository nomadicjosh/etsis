<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Bind a section to the reviewed course definition. */
final readonly class BindSectionCourseCommand implements Command
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
