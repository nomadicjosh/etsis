<?php

declare(strict_types=1);

namespace Domain\Communications\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Retire or restore a template. */
final readonly class RetireCampaignTemplateCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public bool $retired,
    ) {
    }
}
