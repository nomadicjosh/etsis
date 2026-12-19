<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed grading-scale change as a new version. */
final readonly class ChangeGradingScaleCommand implements Command
{
    public function __construct(
        public ?EntityId $program,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
