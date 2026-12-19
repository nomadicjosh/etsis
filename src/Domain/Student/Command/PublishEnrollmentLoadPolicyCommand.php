<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes the reviewed enrollment load policy under the caller's operation. */
final readonly class PublishEnrollmentLoadPolicyCommand implements Command
{
    public function __construct(
        public ?EntityId $program,
        public EntityId $operation,
        #[\SensitiveParameter] public ?array $definition,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
