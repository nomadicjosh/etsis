<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;

/** One page of account security notices whose delivery was uncertain; the read records nothing. */
final readonly class UncertainSecurityNoticesQuery implements Query
{
    public function __construct(public ?string $after = null)
    {
    }
}
