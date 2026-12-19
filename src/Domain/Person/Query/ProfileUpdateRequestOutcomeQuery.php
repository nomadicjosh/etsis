<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The confirmation of an action this actor recorded on a profile update request, read after the command. */
final readonly class ProfileUpdateRequestOutcomeQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public EntityId $requestId,
        public bool $staff,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
