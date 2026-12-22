<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;

/** Reads back an executed console operation's receipt for the same operator and review; records nothing. */
final readonly class ExecutedConsoleOperationQuery implements Query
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
