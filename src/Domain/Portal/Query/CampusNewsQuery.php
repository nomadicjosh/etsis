<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** News for the signed-in campus member, limited to the expected profile owner. */
final readonly class CampusNewsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
