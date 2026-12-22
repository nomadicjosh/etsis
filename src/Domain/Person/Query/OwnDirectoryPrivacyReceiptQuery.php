<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A receipt for the signed-in student's privacy choice (audited). */
final readonly class OwnDirectoryPrivacyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $reference,
    ) {
    }
}
