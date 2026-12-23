<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed delivery decision. */
final readonly class ConfirmCampaignDeliveryDecisionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $delivery,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
