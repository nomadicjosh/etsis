<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Request a transcript for the signed-in student; a repeated identifier with the same intent is accepted once. */
final readonly class RequestTranscriptCommand implements Command
{
    public function __construct(
        public EntityId $request,
        public EntityId $student,
        public string $delivery,
        #[\SensitiveParameter] public string $recipient,
    ) {
    }
}
