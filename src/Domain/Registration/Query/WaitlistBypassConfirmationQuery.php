<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a waitlist bypass the caller recorded under the reviewed proof. */
final readonly class WaitlistBypassConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $student,
        public EntityId $person,
        public EntityId $entry,
        public EntityId $operation,
        public int $version,
        public string $assessmentRevision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
