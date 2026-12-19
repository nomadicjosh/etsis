<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether this actor's upload reference was recorded, without reading the file. */
final readonly class AdmissionDocumentUploadReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $upload,
        public bool $staff,
    ) {
    }
}
