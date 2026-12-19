<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's transcript notifications. */
final readonly class TranscriptUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
