<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Communications\Enum\CampaignChannel;
use Domain\Shared\ValueObject\EntityId;

/** Create a private message template under the caller's id. */
final readonly class CreateCampaignTemplateCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $subject,
        #[\SensitiveParameter] public string $body,
        public CampaignChannel $channel,
    ) {
    }
}
