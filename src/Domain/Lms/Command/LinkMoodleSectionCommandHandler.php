<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleSectionSyncService;

final readonly class LinkMoodleSectionCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleSectionSyncService $sections,
    ) {
    }

    public function handle(LinkMoodleSectionCommand|Command $command): void
    {
        /** @var LinkMoodleSectionCommand $command */
        $this->sections->link($command->section, $command->course, $command->reason, $command->acknowledged);
    }
}
