<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** The retention period, students waiting for review and active legal holds; records nothing. */
final readonly class AdvisingRetentionQuery implements Query
{
    public function __construct(public ?string $after = null)
    {
    }
}
