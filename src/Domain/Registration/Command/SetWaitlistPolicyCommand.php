<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed section waitlist policy under its review operation. */
final readonly class SetWaitlistPolicyCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
        public array $policy,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
