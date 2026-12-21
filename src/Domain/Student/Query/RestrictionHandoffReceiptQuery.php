<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The handoff a review ticket confirmed, read with an audit entry. */
final readonly class RestrictionHandoffReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
