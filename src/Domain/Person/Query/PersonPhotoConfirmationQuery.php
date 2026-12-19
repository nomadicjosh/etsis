<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded outcome of a confirmed photo draft. */
final readonly class PersonPhotoConfirmationQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public EntityId $draft,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
