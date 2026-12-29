<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Set, change or clear a term's census date against the version staff reviewed. */
final readonly class SaveTermCensusDateCommand implements Command
{
    public function __construct(
        public EntityId $term,
        public ?string $censusOn,
        public int $version,
    ) {
    }
}
