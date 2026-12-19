<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a section meeting plan; seals a proof and records nothing. */
final readonly class SectionMeetingPlanReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
