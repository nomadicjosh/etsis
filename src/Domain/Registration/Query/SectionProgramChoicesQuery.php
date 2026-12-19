<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Programs that may be added to a section's eligibility. */
final readonly class SectionProgramChoicesQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
