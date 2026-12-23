<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The publication accepted for a review; records nothing. */
final readonly class PublishedPublicEventQuery implements Query
{
    public function __construct(
        public EntityId $booking,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
