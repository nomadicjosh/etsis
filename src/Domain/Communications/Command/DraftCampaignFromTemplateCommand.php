<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Copy a template into a new draft under the caller's id. */
final readonly class DraftCampaignFromTemplateCommand implements Command
{
    public function __construct(
        public EntityId $template,
        public int $version,
        public EntityId $draft,
    ) {
    }
}
