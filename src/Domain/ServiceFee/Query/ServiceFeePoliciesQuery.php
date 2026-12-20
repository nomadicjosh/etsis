<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;

/** The published application and transcript fee policies. */
final readonly class ServiceFeePoliciesQuery implements Query
{
    public function __construct()
    {
    }
}
