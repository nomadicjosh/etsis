<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted menu publication; records nothing. */
final readonly class PublishedWebsiteMenuQuery implements Query
{
    public function __construct(
        public string $slot,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
