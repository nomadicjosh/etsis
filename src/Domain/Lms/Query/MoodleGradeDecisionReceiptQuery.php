<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Audited read of the saved decision for a review token; changes no decision. */
final readonly class MoodleGradeDecisionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
