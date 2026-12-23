<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Portal\ValueObject\PublicationWindow;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed page publication action. */
final readonly class ConfirmWebsitePageCommand implements Command
{
    public function __construct(
        public string $page,
        public EntityId $operation,
        public string $action,
        public string $revision,
        public PublicationWindow $window,
        public ?string $note,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
