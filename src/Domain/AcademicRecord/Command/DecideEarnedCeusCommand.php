<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed earned CEU decision. */
final readonly class DecideEarnedCeusCommand implements Command
{
    /** @param array<mixed> $decision */
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        #[\SensitiveParameter] public array $decision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
