<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's admission updates, metadata only. */
final readonly class AdmissionUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
