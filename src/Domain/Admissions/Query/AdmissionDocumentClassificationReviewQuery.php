<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a document's retention category change and issues the proof; nothing changes. */
final readonly class AdmissionDocumentClassificationReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public int $version,
        public EntityId $category,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
