<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusAnnouncementService;

final readonly class MarkCampusAnnouncementReadCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusAnnouncementService $service,
    ) {
    }

    public function handle(MarkCampusAnnouncementReadCommand|Command $command): void
    {
        /** @var MarkCampusAnnouncementReadCommand $command */
        $this->service->read($command->id, $command->revision);
    }
}
