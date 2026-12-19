<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded entry-term approval of a confirmed review, for the actor who confirmed it. */
final readonly class AdmissionEntryTermConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
