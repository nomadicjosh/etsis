<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;

/** Audited read of a Moodle account that seals a proof for linking; records no link. */
final readonly class MoodlePersonLinkReviewQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public MoodleExternalId $external,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
