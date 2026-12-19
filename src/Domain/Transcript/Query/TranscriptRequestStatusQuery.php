<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current status of one of the signed-in owner's transcript requests. */
final readonly class TranscriptRequestStatusQuery implements Query
{
    public function __construct(public EntityId $request)
    {
    }
}
