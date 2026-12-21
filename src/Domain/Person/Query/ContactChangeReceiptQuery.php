<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\Service\ProfileLedger;
use Domain\Shared\ValueObject\EntityId;

/** An audited receipt for a recorded contact change, or null. */
final readonly class ContactChangeReceiptQuery implements Query
{
    public const int MAX_VERSION = ProfileLedger::MAX_EVENTS;

    public function __construct(
        public EntityId $person,
        public bool $staff,
        public string $area,
        public int $version,
        #[\SensitiveParameter] public ?array $submission = null,
    ) {
    }
}
