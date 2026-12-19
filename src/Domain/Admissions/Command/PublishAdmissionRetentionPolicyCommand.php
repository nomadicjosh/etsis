<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Admissions\ValueObject\AdmissionRetentionDefinition;
use Domain\Shared\ValueObject\EntityId;

/** Publishes a reviewed document retention policy. */
final readonly class PublishAdmissionRetentionPolicyCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public AdmissionRetentionDefinition $definition,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
