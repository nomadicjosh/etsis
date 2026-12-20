<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Lms\ValueObject\MoodleAccountDraft;
use Domain\Shared\ValueObject\EntityId;

/** Seal a proof for a Moodle account creation request; records no request. */
final readonly class MoodleAccountRequestReviewQuery implements Query
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public MoodleAccountDraft $draft,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
