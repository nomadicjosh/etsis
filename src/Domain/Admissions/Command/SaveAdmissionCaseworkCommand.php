<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save an application's working checklist and assignment against its reviewed version. */
final readonly class SaveAdmissionCaseworkCommand implements Command
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public array $values,
        public int $version,
        public string $claim,
        public ?EntityId $assignee = null,
        public ?EntityId $assigneePerson = null,
    ) {
    }
}
