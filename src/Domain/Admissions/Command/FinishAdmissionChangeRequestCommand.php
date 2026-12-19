<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancels (applicant) or closes (staff) a follow-up request. */
final readonly class FinishAdmissionChangeRequestCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public bool $mine,
        public int $version,
        public int $revision,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
