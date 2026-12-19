<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Changes a document's retention hold, cutoff and applicant visibility. */
final readonly class RetainAdmissionDocumentCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public int $version,
        public bool $hold,
        public ?string $until,
        public bool $visible,
    ) {
    }
}
