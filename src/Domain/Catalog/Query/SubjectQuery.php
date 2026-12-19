<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One subject by identity or exact code. */
final readonly class SubjectQuery implements Query
{
    public function __construct(
        public ?EntityId $id = null,
        public ?string $code = null,
    ) {
    }
}
