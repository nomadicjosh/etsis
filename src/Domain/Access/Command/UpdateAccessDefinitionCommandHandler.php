<?php

declare(strict_types=1);

namespace Domain\Access\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Access\Service\AccessService;

final readonly class UpdateAccessDefinitionCommandHandler implements CommandHandler
{
    public function __construct(private AccessService $service)
    {
    }

    public function handle(Command $command): void
    {
        if (!$command instanceof UpdateAccessDefinitionCommand) {
            throw new \InvalidArgumentException('Unexpected command.');
        }
        $this->service->updateDescription($command->kind, $command->id, $command->description);
    }
}
