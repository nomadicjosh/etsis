<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Place a legal hold on a student's advising records. */
final readonly class PlaceAdvisingLegalHoldCommand implements Command
{
    public function __construct(
        public string $institutionalId,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
    ) {
    }
}
