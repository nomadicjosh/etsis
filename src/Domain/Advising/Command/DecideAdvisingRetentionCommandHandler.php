<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes, rechecks, locks, records the decision, audits and commits. */
final readonly class DecideAdvisingRetentionCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(DecideAdvisingRetentionCommand|Command $command): void
    {
        /** @var DecideAdvisingRetentionCommand $m */
        $m = $command;
        $this->retention->confirm($m->queue, $m->version, $m->action, $m->reason, $m->operation, $m->token, $m->years);
    }
}
