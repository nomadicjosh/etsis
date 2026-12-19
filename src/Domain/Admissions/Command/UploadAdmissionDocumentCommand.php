<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Uploads a document under the caller's upload reference; it stays quarantined until scanned. */
final readonly class UploadAdmissionDocumentCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $upload,
        #[\SensitiveParameter] public string $filename,
        #[\SensitiveParameter] public string $bytes,
        public bool $staff,
        public bool $visible,
    ) {
    }
}
