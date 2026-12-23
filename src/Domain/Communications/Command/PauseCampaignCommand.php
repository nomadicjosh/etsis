<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Pause or resume a queued message. */
final readonly class PauseCampaignCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public bool $pause,
    ) {
    }
}
