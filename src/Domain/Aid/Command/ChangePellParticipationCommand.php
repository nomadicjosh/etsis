<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;

/** Turn Pell on or off, against the decision version the administrator reviewed. */
final readonly class ChangePellParticipationCommand implements Command
{
    public function __construct(
        public int $version,
        public bool $enabled,
        public string $reason,
    ) {
    }
}
