<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class AcceptTransferCourseCommandHandler implements CommandHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    public function handle(AcceptTransferCourseCommand|Command $command): void
    {
        /** @var AcceptTransferCourseCommand $command */
        $this->service->commit($command->student, $command->award, $command->token);
    }
}
