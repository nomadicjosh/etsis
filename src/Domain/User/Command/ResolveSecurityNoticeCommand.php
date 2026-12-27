<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Resend or dismiss an uncertain account security notice exactly as the operator reviewed it. */
final readonly class ResolveSecurityNoticeCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
