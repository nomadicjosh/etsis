<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queue a reviewed message for its recipients. */
final readonly class QueueCampaignCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public array $recipients,
        public int $version,
        #[\SensitiveParameter] public ?string $smsReview = null,
    ) {
    }
}
