<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Link a person to the reviewed Moodle account. */
final readonly class ApproveMoodlePersonLinkCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
