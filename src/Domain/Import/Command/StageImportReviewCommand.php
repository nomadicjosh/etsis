<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;

/** Stores a server-produced import preview for review under a caller-supplied id and secret. */
final readonly class StageImportReviewCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public ImportReviewSecret $secret,
        public string $target,
        #[\SensitiveParameter] public array $request,
        #[\SensitiveParameter] public array $preview,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(
            get_object_vars($this),
            ['secret' => '[redacted]', 'request' => '[redacted]', 'preview' => '[redacted]'],
        );
    }
}
