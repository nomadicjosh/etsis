<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class ConfirmTuitionReviewCommandHandler implements CommandHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(ConfirmTuitionReviewCommand|Command $command): void
    {
        /** @var ConfirmTuitionReviewCommand $command */
        $this->service->confirm($command->token);
    }
}
