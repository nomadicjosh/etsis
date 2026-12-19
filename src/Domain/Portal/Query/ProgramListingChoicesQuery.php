<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published definitions a program's website listing may show. */
final readonly class ProgramListingChoicesQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public ?EntityId $after = null,
    ) {
    }
}
