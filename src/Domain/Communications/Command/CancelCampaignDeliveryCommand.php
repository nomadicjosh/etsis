<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancel background delivery. */
final readonly class CancelCampaignDeliveryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
    ) {
    }
}
