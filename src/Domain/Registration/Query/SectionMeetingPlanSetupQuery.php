<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Section meeting plan setup. */
final readonly class SectionMeetingPlanSetupQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
