<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Course;
use Domain\Registration\Service\RegistrarCatalogService;

final readonly class AddCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrarCatalogService $catalog,
    ) {
    }

    public function handle(AddCourseCommand|Command $command): void
    {
        /** @var AddCourseCommand $command */
        $this->catalog->addCourse(new Course($command->id, $command->code, $command->title, $command->creditsMilli));
    }
}
