<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;

/** Save reviewed institutional text settings. */
final readonly class ConfirmSmsSettingsCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
