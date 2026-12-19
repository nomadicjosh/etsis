<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrarCatalogService;

final readonly class RequireCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrarCatalogService $catalog,
    ) {
    }

    public function handle(RequireCourseCommand|Command $command): void
    {
        /** @var RequireCourseCommand $command */
        $this->catalog->requireCourse($command->course, $command->required);
    }
}
