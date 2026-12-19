<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\ValueObject\EnrollmentLoadPolicySelection;

/** The result of the load determination this actor recorded under the reviewed proof. */
final readonly class RecordedLoadDeterminationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
        public ?EnrollmentLoadPolicySelection $selection,
    ) {
    }
}
