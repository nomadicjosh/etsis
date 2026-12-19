<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Confirm an earlier transcript request by its original intent; null when it does not match. */
final readonly class TranscriptRequestReceiptQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $student,
        public string $delivery,
        #[\SensitiveParameter] public string $recipient,
    ) {
    }
}
