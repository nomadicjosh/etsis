<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Approves disposing of a reviewed document. */
final readonly class PurgeAdmissionDocumentCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
