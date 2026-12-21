<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a return from hiatus and issues its review proof. */
final readonly class ReviewHiatusReturnQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
        public DateTimeImmutable $returnOn,
    ) {
    }
}
