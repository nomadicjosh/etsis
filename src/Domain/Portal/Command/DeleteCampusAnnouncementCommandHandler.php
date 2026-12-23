<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusAnnouncementService;

final readonly class DeleteCampusAnnouncementCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusAnnouncementService $service,
    ) {
    }

    public function handle(DeleteCampusAnnouncementCommand|Command $command): void
    {
        /** @var DeleteCampusAnnouncementCommand $command */
        $this->service->delete($command->id, $command->revision);
    }
}
