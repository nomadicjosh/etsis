<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded load determination, through the owner or advisor channel. */
final readonly class LoadDeterminationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public EntityId $reference,
        public string $channel,
    ) {
    }
}
