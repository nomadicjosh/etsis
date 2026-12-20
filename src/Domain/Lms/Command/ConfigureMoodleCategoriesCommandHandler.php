<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleCategoryService;

final readonly class ConfigureMoodleCategoriesCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleCategoryService $categories,
    ) {
    }

    public function handle(ConfigureMoodleCategoriesCommand|Command $command): void
    {
        /** @var ConfigureMoodleCategoriesCommand $command */
        $this->categories->configure($command->source, $command->version);
    }
}
