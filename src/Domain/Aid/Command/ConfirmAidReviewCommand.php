<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;

/** Confirms a reviewed aid fund or package action. */
final readonly class ConfirmAidReviewCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public string $mode,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['token'], '[redacted]'));
    }
}
