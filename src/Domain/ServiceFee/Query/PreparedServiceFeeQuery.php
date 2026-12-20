<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The fee that staff preparation left for a person and target; reading it records nothing. */
final readonly class PreparedServiceFeeQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public string $purpose,
        public array $target,
    ) {
    }
}
