<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a course record against the revision staff reviewed. */
final readonly class SaveCatalogCourseCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $title,
        public int $creditsMilli,
        public bool $active,
        public string $revision,
    ) {
    }
}
