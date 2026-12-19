<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's saved waitlist request or withdrawal in a section. */
final readonly class WaitlistRequestReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $operation,
        public bool $staff,
    ) {
    }
}
