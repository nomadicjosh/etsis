<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Retire or restore an offering template under a caller-supplied operation. */
final readonly class ChangeOfferingTemplateStatusCommand implements Command
{
    public function __construct(
        public EntityId $template,
        public EntityId $operation,
        public int $version,
        public bool $active,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
