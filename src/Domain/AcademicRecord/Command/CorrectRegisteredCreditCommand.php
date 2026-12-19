<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records the reviewed registered credit correction under the caller's operation. */
final readonly class CorrectRegisteredCreditCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $operation,
        public int $expectedVersion,
        public int $expectedPosition,
        public int $previousRegisteredMilli,
        public int $registeredMilli,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
