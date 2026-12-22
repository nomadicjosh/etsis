<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;

/** Queues a reviewed import; it never creates catalog or person records. */
final readonly class SubmitImportReviewCommand implements Command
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
