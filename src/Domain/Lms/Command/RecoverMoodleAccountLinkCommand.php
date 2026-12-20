<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record the reviewed link recovery. */
final readonly class RecoverMoodleAccountLinkCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
