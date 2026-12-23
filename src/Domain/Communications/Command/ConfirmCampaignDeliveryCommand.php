<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Authorize reviewed background delivery. */
final readonly class ConfirmCampaignDeliveryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
