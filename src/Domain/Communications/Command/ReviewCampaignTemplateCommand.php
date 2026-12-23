<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Submit, withdraw, approve or return a template. */
final readonly class ReviewCampaignTemplateCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
    ) {
    }
}
