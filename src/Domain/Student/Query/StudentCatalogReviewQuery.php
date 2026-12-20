<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a catalog-year change; only seals a proof. */
final readonly class StudentCatalogReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $catalog,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
