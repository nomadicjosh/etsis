<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Graduation\Service\GraduationService;

/** The group is atomic; every member keeps its own review, authority and receipt. */
final readonly class ConfirmGraduationGroupCommandHandler implements CommandHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(ConfirmGraduationGroupCommand|Command $command): void
    {
        /** @var ConfirmGraduationGroupCommand $command */
        $this->graduation->confirmGroup($command->reviews);
    }
}
