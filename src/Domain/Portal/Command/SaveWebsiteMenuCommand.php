<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Portal\ValueObject\NavigationTree;

/** Saves a website menu draft. */
final readonly class SaveWebsiteMenuCommand implements Command
{
    public function __construct(
        public string $slot,
        public NavigationTree $tree,
        public string $revision,
    ) {
    }
}
