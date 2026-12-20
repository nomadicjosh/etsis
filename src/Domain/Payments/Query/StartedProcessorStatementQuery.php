<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The working statement started for a payout; records nothing. */
final readonly class StartedProcessorStatementQuery implements Query
{
    public function __construct(
        public EntityId $connection,
        public string $payout,
    ) {
    }
}
