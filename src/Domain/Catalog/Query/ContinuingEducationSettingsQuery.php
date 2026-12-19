<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A course or section CEU draft and its choices. */
final readonly class ContinuingEducationSettingsQuery implements Query
{
    public function __construct(
        public string $kind,
        public EntityId $record,
    ) {
    }
}
