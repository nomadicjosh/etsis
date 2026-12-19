<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current photo, or a staged draft preview, as JPEG bytes. */
final readonly class PersonPhotoContentQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public ?EntityId $draft = null,
    ) {
    }
}
