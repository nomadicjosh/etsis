<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded result of a confirmed withdrawal review, for the actor who confirmed it. */
final readonly class AdmissionWithdrawalConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
        public bool $mine,
    ) {
    }
}
