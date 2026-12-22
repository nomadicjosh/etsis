<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;

/** Executes a reviewed console operation once per review. */
final readonly class ExecuteConsoleOperationCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['token' => '[redacted]']);
    }
}
