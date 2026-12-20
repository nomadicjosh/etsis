<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferService;

final readonly class AddExternalCourseCommandHandler implements CommandHandler
{
    public function __construct(private TransferService $service)
    {
    }

    public function handle(AddExternalCourseCommand|Command $command): void
    {
        /** @var AddExternalCourseCommand $command */
        $this->service->addExternalCourse($command->institution, $command->code, $command->title, $command->id);
    }
}
