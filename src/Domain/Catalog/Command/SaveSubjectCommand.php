<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create or update a subject; a new one takes the caller's id. */
final readonly class SaveSubjectCommand implements Command
{
    public function __construct(
        public ?EntityId $id,
        public EntityId $newId,
        public string $code,
        public string $title,
        public bool $active,
        public ?string $revision,
    ) {
    }
}
