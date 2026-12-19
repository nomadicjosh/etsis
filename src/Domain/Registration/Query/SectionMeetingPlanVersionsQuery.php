<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published section meeting plan versions. */
final readonly class SectionMeetingPlanVersionsQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?string $cursor = null,
    ) {
    }
}
