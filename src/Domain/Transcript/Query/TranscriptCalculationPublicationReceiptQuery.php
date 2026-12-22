<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in publisher's receipt for a calculation publication; the read is audited. */
final readonly class TranscriptCalculationPublicationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
