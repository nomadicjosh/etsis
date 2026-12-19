<?php

declare(strict_types=1);

namespace Domain\Rules\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Rules\Service\RuleService;

final readonly class CreateRuleSetCommandHandler implements CommandHandler
{
    public function __construct(
        private RuleService $rules,
    ) {
    }

    public function handle(CreateRuleSetCommand|Command $command): void
    {
        /** @var CreateRuleSetCommand $command */
        $this->rules->save($command->name, $command->rules, $command->id);
    }
}
