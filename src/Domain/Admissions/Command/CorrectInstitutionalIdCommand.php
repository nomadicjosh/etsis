<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assign or generate a person's institutional ID, with a reason, against the reviewed identity version. */
final readonly class CorrectInstitutionalIdCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public ?string $institutionalId,
        public int $identityVersion,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
