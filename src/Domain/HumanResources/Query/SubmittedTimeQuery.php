<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Read back submitted time. */
final readonly class SubmittedTimeQuery implements Query
{
    public function __construct(
        public EntityId $employee,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public EntityId $operation,
        public ?EntityId $position,
        public ?int $positionVersion,
    ) {
    }
}
