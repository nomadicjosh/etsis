<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The prepared transcript document as PDF bytes. */
final readonly class TranscriptDocumentPdfQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
    ) {
    }
}
