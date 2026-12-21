<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The attribution recorded under this operation, exactly as the attribution returned it. */
final readonly class ArchivedMarkAttributionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $kind,
        public EntityId $mark,
        public int $version,
        public EntityId $operation,
        public string $sourceHash,
        #[\SensitiveParameter] public string $evidence,
        #[\SensitiveParameter] public string $reason,
        public bool $verified,
        public int $attributionVersion,
        public ?EntityId $target,
    ) {
    }
}
