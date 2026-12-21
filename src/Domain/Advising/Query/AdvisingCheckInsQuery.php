<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student pursuit's advising check-ins (an audited read). */
final readonly class AdvisingCheckInsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public bool $finished,
        public ?EntityId $after,
        public ?EntityId $checkIn,
    ) {
    }
}
