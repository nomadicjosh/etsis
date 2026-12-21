<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An audited read of a recorded delivery receipt. */
final readonly class TranscriptDeliveryReceiptQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
        public EntityId $operation,
    ) {
    }
}
