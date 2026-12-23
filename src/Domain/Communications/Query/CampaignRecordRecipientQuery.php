<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Communications\Enum\RecordRecipientSource;
use Domain\Shared\ValueObject\EntityId;

/** The recipient for a message started from a record. */
final readonly class CampaignRecordRecipientQuery implements Query
{
    public function __construct(
        public RecordRecipientSource $source,
        public EntityId $record,
    ) {
    }
}
