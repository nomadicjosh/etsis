<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Portal\ValueObject\PublicationWindow;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed campus content transition, idempotent per operation. */
final readonly class ConfirmCampusContentCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public string $action,
        public string $revision,
        public PublicationWindow $window,
        #[\SensitiveParameter] public ?string $note,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
