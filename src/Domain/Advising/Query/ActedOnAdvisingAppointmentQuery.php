<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted appointment action. */
final readonly class ActedOnAdvisingAppointmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public EntityId $operation,
        public string $action,
        public int $version,
        public ?array $time,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
