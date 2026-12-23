<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Edit a message draft or template. */
final readonly class EditCampaignCommand implements Command
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $subject,
        #[\SensitiveParameter] public string $body,
        public int $version,
    ) {
    }
}
