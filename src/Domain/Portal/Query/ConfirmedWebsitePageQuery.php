<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Portal\ValueObject\PublicationWindow;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted page publication action; records nothing. */
final readonly class ConfirmedWebsitePageQuery implements Query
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
