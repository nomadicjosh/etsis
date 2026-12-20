<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed receiving decision. */
final readonly class ConfirmInternalTransferCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $operation,
        public string $action,
        /** @var array<string,mixed> */
        public array $request,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
