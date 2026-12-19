<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Review a registration window change for a term and seal a proof. */
final readonly class RegistrationWindowReviewQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public DateTimeImmutable $opensAt,
        public DateTimeImmutable $closesAt,
        public int $courseLimit,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
