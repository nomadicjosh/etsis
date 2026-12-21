<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Respond to, close or cancel an advising check-in. */
final readonly class ActOnAdvisingCheckInCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
