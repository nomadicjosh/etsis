<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an accepted ISIR decision, read without recording anything. */
final readonly class RecordedIsirDecisionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        public string $choice,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
        public bool $verified,
    ) {
    }
}
