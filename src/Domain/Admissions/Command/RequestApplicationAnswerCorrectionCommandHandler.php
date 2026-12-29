<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationAnswerCorrectionService;

final readonly class RequestApplicationAnswerCorrectionCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationAnswerCorrectionService $service)
    {
    }

    public function handle(RequestApplicationAnswerCorrectionCommand|Command $command): void
    {
        /** @var RequestApplicationAnswerCorrectionCommand $command */
        $c = $command;
        $this->service->request($c->application, $c->request, $c->field, $c->value, $c->reason, $c->revision);
    }
}
