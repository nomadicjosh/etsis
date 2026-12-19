<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed retention category for a document. */
final readonly class ClassifyAdmissionDocumentCommand implements Command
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
