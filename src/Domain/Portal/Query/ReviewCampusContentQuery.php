<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Portal\ValueObject\PublicationWindow;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a campus content transition and seals a proof; nothing is recorded. */
final readonly class ReviewCampusContentQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $action,
        public string $revision,
        public PublicationWindow $window,
        #[\SensitiveParameter] public ?string $note,
    ) {
    }
}
