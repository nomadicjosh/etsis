<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Returns a document to quarantine for another malware scan. */
final readonly class RescanAdmissionDocumentCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public int $version,
    ) {
    }
}
