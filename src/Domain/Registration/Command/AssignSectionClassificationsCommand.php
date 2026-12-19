<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assign a section's classifications against its reviewed revision. */
final readonly class AssignSectionClassificationsCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public ?EntityId $method,
        public ?EntityId $campus,
        public ?EntityId $reportingGroup,
        public string $revision,
    ) {
    }
}
