<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A saved appointment action, optionally compared with a resubmission (an audited read). */
final readonly class AdvisingAppointmentReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $appointment,
        public EntityId $reference,
        #[\SensitiveParameter] public ?array $submission,
        public bool $compare,
    ) {
    }
}
