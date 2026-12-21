<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record an advising check-in. */
final readonly class RecordAdvisingCheckInCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public string $heldOn,
        public ?string $dueOn,
        #[\SensitiveParameter] public string $nextStep,
        #[\SensitiveParameter] public string $privateNote,
    ) {
    }
}
