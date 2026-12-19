<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The outcome of this actor's confirmed hold decision. */
final readonly class AdmissionDocumentHoldConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $operation,
        public string $scope,
        public string $action,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
