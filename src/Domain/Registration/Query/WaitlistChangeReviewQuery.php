<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a waitlist request, withdrawal or removal; it seals a proof and changes nothing. */
final readonly class WaitlistChangeReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public string $action,
        public bool $staff,
        public ?EntityId $entry,
        #[\SensitiveParameter] public ?string $reason = null,
        public ?int $creditsMilli = null,
    ) {
    }
}
