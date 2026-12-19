<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Copy a course as an inactive draft under the operation the caller chose. */
final readonly class CloneCourseCommand implements Command
{
    public function __construct(
        public EntityId $source,
        public EntityId $operation,
        public string $code,
        public string $title,
        public int $creditsMilli,
        public array $prerequisites,
        public string $revision,
    ) {
    }
}
