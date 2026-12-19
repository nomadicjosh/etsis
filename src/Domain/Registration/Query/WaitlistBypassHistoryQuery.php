<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section's recorded waitlist bypasses, newest first. */
final readonly class WaitlistBypassHistoryQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?int $before = null,
        public ?int $through = null,
    ) {
    }
}
