<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted resend or dismissal for the operator who made it; records nothing. */
final readonly class ResolvedSecurityNoticeQuery implements Query
{
    public function __construct(
        public EntityId $notice,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
    ) {
    }
}
