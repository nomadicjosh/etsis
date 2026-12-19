<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\ValueObject\EnrollmentLoadPolicySelection;

/** Reviews a load determination and seals the proof that recording requires. */
final readonly class LoadDeterminationReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        #[\SensitiveParameter] public string $reason,
        public ?EnrollmentLoadPolicySelection $selection,
    ) {
    }
}
