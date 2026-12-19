<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Opens an applicant follow-up request under the identifier the applicant supplied. */
final readonly class RequestAdmissionChangeCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public string $area,
        #[\SensitiveParameter] public string $message,
        public int $revision,
    ) {
    }
}
