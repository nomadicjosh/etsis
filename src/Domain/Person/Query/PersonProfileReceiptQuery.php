<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\Service\ProfileLedger;
use Domain\Shared\ValueObject\EntityId;

/** The receipt for a recorded profile correction, or null. */
final readonly class PersonProfileReceiptQuery implements Query
{
    public const int MAX_VERSION = ProfileLedger::MAX_EVENTS;

    public function __construct(
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] public ?array $submission = null,
    ) {
    }
}
