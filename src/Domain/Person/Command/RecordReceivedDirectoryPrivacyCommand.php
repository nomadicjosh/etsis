<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed, received privacy request. */
final readonly class RecordReceivedDirectoryPrivacyCommand implements Command
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public ReceivedDirectoryPrivacyRequest $request,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
