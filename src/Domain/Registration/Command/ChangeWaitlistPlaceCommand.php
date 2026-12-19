<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed waitlist request, withdrawal or removal under its review operation. */
final readonly class ChangeWaitlistPlaceCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $operation,
        public string $action,
        public bool $staff,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        #[\SensitiveParameter] public ?string $reason = null,
        public ?int $creditsMilli = null,
    ) {
    }
}
