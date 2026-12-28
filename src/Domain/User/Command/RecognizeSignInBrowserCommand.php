<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;

/** The signed-in reader's browser token, and the user agent read once for a coarse browser family. */
final readonly class RecognizeSignInBrowserCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public ?string $userAgent = null,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['token' => '[redacted]'];
    }
}
