<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an ISIR decision and issues its review proof. */
final readonly class ReviewIsirDecisionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        public string $choice,
        #[\SensitiveParameter] public string $reason,
        public bool $verified,
    ) {
    }
}
