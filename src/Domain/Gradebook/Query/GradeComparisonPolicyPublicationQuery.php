<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a grade-comparison publication confirmed under this review. */
final readonly class GradeComparisonPolicyPublicationQuery implements Query
{
    public function __construct(
        public EntityId $publication,
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
