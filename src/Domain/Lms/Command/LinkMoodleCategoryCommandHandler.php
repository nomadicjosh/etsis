<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleCategoryService;

final readonly class LinkMoodleCategoryCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleCategoryService $categories,
    ) {
    }

    public function handle(LinkMoodleCategoryCommand|Command $command): void
    {
        /** @var LinkMoodleCategoryCommand $command */
        $this->categories->link($command->reference, $command->category, $command->acknowledged, $command->reason);
    }
}
