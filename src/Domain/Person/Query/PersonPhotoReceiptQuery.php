<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt for a recorded photo change, if the actor recorded it. */
final readonly class PersonPhotoReceiptQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public EntityId $draft,
        #[\SensitiveParameter] public ?string $token = null,
    ) {
    }
}
