<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Creates a portal draft under a caller-supplied id. */
final readonly class CreatePortalPostCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $kind,
        public string $code,
        public string $title,
        #[\SensitiveParameter] public string $content,
    ) {
    }
}
