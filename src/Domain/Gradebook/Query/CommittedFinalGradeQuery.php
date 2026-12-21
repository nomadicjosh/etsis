<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The final grade decision recorded under a review proof, as the store receipt. */
final readonly class CommittedFinalGradeQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
