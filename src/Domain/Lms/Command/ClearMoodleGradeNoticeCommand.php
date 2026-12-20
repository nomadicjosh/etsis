<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark the signed-in staff member's own notice read, or delete it. */
final readonly class ClearMoodleGradeNoticeCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
        public bool $delete,
    ) {
    }
}
