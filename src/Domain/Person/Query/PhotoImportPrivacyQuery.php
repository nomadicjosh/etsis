<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Directory privacy notice for a person matched by a photo import. */
final readonly class PhotoImportPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
