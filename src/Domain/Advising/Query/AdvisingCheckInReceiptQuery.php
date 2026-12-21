<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A saved check-in action, optionally compared with a resubmission (an audited read). */
final readonly class AdvisingCheckInReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $checkIn,
        public string $action,
        #[\SensitiveParameter] public ?array $submission,
        public bool $compare,
    ) {
    }
}
