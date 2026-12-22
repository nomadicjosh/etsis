<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Person\ValueObject\NotificationPreferences;
use Domain\Shared\ValueObject\EntityId;

/** Save a person's notification display preferences. */
final readonly class SaveNotificationPreferencesCommand implements Command
{
    public function __construct(
        public EntityId $person,
        public int $revision,
        public NotificationPreferences $preferences,
        public bool $ownerOnly,
    ) {
    }
}
