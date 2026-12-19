<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\ValueObject\SectionChangeSelection;

/** Reviews a section change and seals its proof; nothing is recorded. */
final readonly class SectionChangeReviewQuery implements Query
{
    public function __construct(
        public SectionChangeSelection $selection,
        public bool $byStaff,
    ) {
    }
}
