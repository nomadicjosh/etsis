<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a section's offered credits (null follows the course default) against the reviewed revision. */
final readonly class SaveSectionCreditsCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public ?int $creditsMilli,
        public string $revision,
        public bool $studentSelectable = false,
    ) {
    }
}
