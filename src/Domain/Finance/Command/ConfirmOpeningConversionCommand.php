<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;

/** Record a reviewed opening conversion step. */
final readonly class ConfirmOpeningConversionCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
