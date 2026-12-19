<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The programs whose students may register for a section. */
final readonly class SectionProgramPolicyQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
