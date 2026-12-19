<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One article visible to the signed-in campus member. */
final readonly class CampusArticleQuery implements Query
{
    public function __construct(
        public string $code,
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
