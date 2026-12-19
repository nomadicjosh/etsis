<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Stage a reviewed photo change as a draft under the caller's new draft id. */
final readonly class StagePersonPhotoCommand implements Command
{
    public function __construct(
        public EntityId $draft,
        public ?EntityId $person,
        public bool $staff,
        public int $version,
        public string $source,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $bytes,
        public string $filename,
        public bool $consent,
    ) {
    }
}
