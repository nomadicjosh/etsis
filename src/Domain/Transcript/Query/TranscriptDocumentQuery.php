<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A prepared transcript document of the request. */
final readonly class TranscriptDocumentQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
    ) {
    }
}
