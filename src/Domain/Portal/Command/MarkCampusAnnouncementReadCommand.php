<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark a campus announcement revision read for the signed-in reader. */
final readonly class MarkCampusAnnouncementReadCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $revision,
    ) {
    }
}
