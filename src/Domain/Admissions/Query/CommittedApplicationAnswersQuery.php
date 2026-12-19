<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a committed answer change. */
final readonly class CommittedApplicationAnswersQuery implements Query
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $token,
        public bool $mine,
    ) {
    }
}
