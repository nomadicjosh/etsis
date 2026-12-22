<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Staff context for recording a received privacy request (audited). */
final readonly class ReceivedDirectoryPrivacyContextQuery implements Query
{
    public function __construct(
        public EntityId $student,
    ) {
    }
}
