<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\OfferingCeuChoice;
use Domain\Shared\ValueObject\EntityId;

/** Save a course or section CEU choice. */
final readonly class SaveContinuingEducationCommand implements Command
{
    public function __construct(
        public string $kind,
        public EntityId $record,
        public OfferingCeuChoice $choice,
        public string $revision,
    ) {
    }
}
