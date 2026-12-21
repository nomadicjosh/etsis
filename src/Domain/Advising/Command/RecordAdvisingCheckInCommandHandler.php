<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class RecordAdvisingCheckInCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    public function handle(RecordAdvisingCheckInCommand|Command $command): void
    {
        /** @var RecordAdvisingCheckInCommand $command */
        $c = $command;
        $this->service->record(
            $c->student,
            $c->pursuit,
            $c->channel,
            $c->id,
            $c->heldOn,
            $c->dueOn,
            $c->nextStep,
            $c->privateNote,
        );
    }
}
