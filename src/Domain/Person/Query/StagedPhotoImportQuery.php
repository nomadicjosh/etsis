<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The actor's staged photo archive review and its submission proof. */
final readonly class StagedPhotoImportQuery implements Query
{
    public function __construct(
        public EntityId $archive,
    ) {
    }
}
