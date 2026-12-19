<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The outcome of this actor's own upload, after UploadAdmissionDocumentCommand. */
final readonly class AdmissionDocumentUploadQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $upload,
        public bool $staff,
    ) {
    }
}
