<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a specialization selection and seals its proof; records nothing. */
final readonly class StudentSpecializationReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public string $revision,
        /** @var array<int,string> */
        public array $specializationIds,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
