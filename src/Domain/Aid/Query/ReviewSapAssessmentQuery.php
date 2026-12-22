<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a SAP policy, schedule or assessment and issues its review proof. */
final readonly class ReviewSapAssessmentQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public ?EntityId $student,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
