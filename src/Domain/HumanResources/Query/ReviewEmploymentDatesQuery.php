<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review an employment period change. */
final readonly class ReviewEmploymentDatesQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public EntityId $period,
        public int $version,
        public string $from,
        public ?string $through,
        public bool $voided,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
