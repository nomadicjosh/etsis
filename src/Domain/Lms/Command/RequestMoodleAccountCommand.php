<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record the reviewed Moodle account creation request and queue it for processing. */
final readonly class RequestMoodleAccountCommand implements Command
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
