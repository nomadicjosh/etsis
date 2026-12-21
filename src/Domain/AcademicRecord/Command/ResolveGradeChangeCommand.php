<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed decision on a grade-change request. */
final readonly class ResolveGradeChangeCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
