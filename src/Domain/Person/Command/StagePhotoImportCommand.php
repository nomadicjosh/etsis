<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Stage a ready photo archive and its queued plan under the caller's new archive id. */
final readonly class StagePhotoImportCommand implements Command
{
    public function __construct(
        public EntityId $archive,
        #[\SensitiveParameter] public string $bytes,
        public string $filename,
        public string $match,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
