<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed graduate-course approval decision under its review operation. */
final readonly class DecideGraduateCourseApprovalCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $pursuit,
        public EntityId $operation,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        public string $effectiveAt,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
