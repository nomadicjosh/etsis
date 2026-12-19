<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The outcome of this actor's recorded document category. */
final readonly class AdmissionDocumentClassificationQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public EntityId $operation,
        public int $version,
        public EntityId $category,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
