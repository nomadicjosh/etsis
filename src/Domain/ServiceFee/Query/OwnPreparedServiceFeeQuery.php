<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;

/** The fee that the signed-in owner's preparation left; reading it records nothing. */
final readonly class OwnPreparedServiceFeeQuery implements Query
{
    public function __construct(
        public string $purpose,
        public array $target,
    ) {
    }
}
