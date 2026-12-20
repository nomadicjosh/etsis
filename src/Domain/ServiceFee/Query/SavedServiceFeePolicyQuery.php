<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;

/** A fee policy at the revision its save produced; reading it records nothing. */
final readonly class SavedServiceFeePolicyQuery implements Query
{
    public function __construct(
        public string $purpose,
        public int $revision,
    ) {
    }
}
