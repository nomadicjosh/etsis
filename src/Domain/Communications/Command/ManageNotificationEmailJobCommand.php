<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Retry or cancel a pending notification email. */
final readonly class ManageNotificationEmailJobCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public EntityId $job,
        public int $version,
        public bool $retry,
        public bool $acknowledgeDuplicate,
    ) {
    }
}
