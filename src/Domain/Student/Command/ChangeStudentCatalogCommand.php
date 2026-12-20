<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed catalog-year change. */
final readonly class ChangeStudentCatalogCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $catalog,
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
