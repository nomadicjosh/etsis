<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Change a transcript request status; owners may only cancel a pending request. */
final readonly class ChangeTranscriptRequestStatusCommand implements Command
{
    public function __construct(
        public EntityId $request,
        public string $status,
        public int $version,
    ) {
    }
}
