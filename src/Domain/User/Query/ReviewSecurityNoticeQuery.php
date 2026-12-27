<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checks a proposed resend or dismissal and issues a short-lived proof; reviewing changes no notice. */
final readonly class ReviewSecurityNoticeQuery implements Query
{
    public function __construct(
        public EntityId $notice,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
