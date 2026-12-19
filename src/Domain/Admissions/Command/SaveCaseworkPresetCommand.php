<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a checklist preset against its reviewed version. */
final readonly class SaveCaseworkPresetCommand implements Command
{
    public function __construct(
        public EntityId $preset,
        #[\SensitiveParameter] public array $values,
        public int $version,
    ) {
    }
}
