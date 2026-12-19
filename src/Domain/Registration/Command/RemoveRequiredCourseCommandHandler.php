<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrarCatalogService;

final readonly class RemoveRequiredCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrarCatalogService $catalog,
    ) {
    }

    public function handle(RemoveRequiredCourseCommand|Command $command): void
    {
        /** @var RemoveRequiredCourseCommand $command */
        $this->catalog->removeRequiredCourse($command->course, $command->required);
    }
}
