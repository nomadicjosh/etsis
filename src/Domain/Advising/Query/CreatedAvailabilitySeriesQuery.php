<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted recurring availability offer. */
final readonly class CreatedAvailabilitySeriesQuery implements Query
{
    public function __construct(
        public EntityId $host,
        public string $channel,
        public EntityId $id,
        public array $pattern,
        public int $minutes,
        #[\SensitiveParameter] public string $message,
        public array $windows,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
