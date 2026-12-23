<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Dismiss a campus announcement revision for the signed-in reader. */
final readonly class DeleteCampusAnnouncementCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $revision,
    ) {
    }
}
