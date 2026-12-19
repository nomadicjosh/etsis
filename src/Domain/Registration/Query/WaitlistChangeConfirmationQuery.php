<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a waitlist change the caller recorded under the reviewed proof. */
final readonly class WaitlistChangeConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $operation,
        public string $action,
        public bool $staff,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        #[\SensitiveParameter] public ?string $reason = null,
        public ?int $creditsMilli = null,
    ) {
    }
}
