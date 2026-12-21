<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes reviewed degree requirements. */
final readonly class PublishDegreeRequirementsCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
