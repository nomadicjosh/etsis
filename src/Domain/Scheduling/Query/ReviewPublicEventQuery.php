<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a public event and seal a publication proof. */
final readonly class ReviewPublicEventQuery implements Query
{
    public function __construct(
        public EntityId $booking,
        public string $title,
        public string $description,
    ) {
    }
}
