<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationAnswerCorrectionService;

final readonly class ResolveApplicationAnswerCorrectionCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationAnswerCorrectionService $service)
    {
    }

    public function handle(ResolveApplicationAnswerCorrectionCommand|Command $command): void
    {
        /** @var ResolveApplicationAnswerCorrectionCommand $command */
        $c = $command;
        $this->service->resolve(
            $c->application,
            $c->request,
            $c->action,
            $c->version,
            $c->revision,
            $c->reason,
            $c->value,
            $c->operation,
        );
    }
}
