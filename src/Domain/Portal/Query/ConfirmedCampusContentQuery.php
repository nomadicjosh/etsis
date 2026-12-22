<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Portal\ValueObject\PublicationWindow;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted campus content confirmation, recording nothing. */
final readonly class ConfirmedCampusContentQuery implements Query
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
