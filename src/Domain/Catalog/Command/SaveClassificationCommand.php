<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create or update a classification; a new one takes the caller's id. */
final readonly class SaveClassificationCommand implements Command
{
    public function __construct(
        public \Domain\Catalog\Enum\ClassificationKind $kind,
        public ?EntityId $id,
        public EntityId $newId,
        public string $code,
        public string $title,
        public bool $active,
        public ?string $revision,
        public ?EntityId $school,
    ) {
    }
}
