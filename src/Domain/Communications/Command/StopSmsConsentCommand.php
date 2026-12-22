<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Stop mobile text consent. */
final readonly class StopSmsConsentCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public int $version,
    ) {
    }
}
