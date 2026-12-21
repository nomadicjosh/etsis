<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed certification of a class's grades. */
final readonly class CertifyClassGradesCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
        public string $revision,
        public int $expectedVersion,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
