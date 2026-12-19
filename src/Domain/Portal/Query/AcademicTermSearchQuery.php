<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Academic terms whose code matches the search, one page at a time. */
final readonly class AcademicTermSearchQuery implements Query
{
    public function __construct(
        public string $code,
        public ?EntityId $after = null,
    ) {
    }
}
