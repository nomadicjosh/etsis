<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Turn notification emails on or off for a person. */
final readonly class SaveNotificationEmailCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public int $version,
        public bool $enabled,
    ) {
    }
}
