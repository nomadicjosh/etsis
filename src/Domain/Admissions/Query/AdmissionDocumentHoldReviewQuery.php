<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews placing or releasing a document hold and issues the proof; nothing changes. */
final readonly class AdmissionDocumentHoldReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $scope,
        public string $action,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
