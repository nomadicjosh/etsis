<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The prepared transcript document as HTML. */
final readonly class TranscriptDocumentHtmlQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
    ) {
    }
}
