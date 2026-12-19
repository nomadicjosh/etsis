<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CoursePublicationService;

final readonly class PublishCourseDefinitionCommandHandler implements CommandHandler
{
    public function __construct(
        private CoursePublicationService $publications,
    ) {
    }

    public function handle(PublishCourseDefinitionCommand|Command $command): void
    {
        /** @var PublishCourseDefinitionCommand $command */
        $this->publications->publish($command->course, $command->token);
    }
}
