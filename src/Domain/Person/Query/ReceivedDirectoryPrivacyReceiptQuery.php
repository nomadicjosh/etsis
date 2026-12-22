<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A receipt for a recorded privacy request (audited). */
final readonly class ReceivedDirectoryPrivacyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $reference,
    ) {
    }
}
