<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review registering a later waitlist request ahead of the queue; it seals a proof and changes nothing. */
final readonly class WaitlistBypassReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $entry,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
