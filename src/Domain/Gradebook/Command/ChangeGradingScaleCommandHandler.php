<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradingScaleService;

final readonly class ChangeGradingScaleCommandHandler implements CommandHandler
{
    public function __construct(private GradingScaleService $scales)
    {
    }

    public function handle(ChangeGradingScaleCommand|Command $command): void
    {
        /** @var ChangeGradingScaleCommand $command */
        $this->scales->commit($command->program, $command->token);
    }
}
