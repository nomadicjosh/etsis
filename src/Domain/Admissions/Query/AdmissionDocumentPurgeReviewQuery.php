<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews disposing of a document and issues the disposal proof; nothing changes. */
final readonly class AdmissionDocumentPurgeReviewQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
