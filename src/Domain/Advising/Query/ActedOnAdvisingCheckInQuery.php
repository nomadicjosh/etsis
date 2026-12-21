<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted check-in action. */
final readonly class ActedOnAdvisingCheckInQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
