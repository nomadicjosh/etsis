<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes, rechecks, locks, records the decision, audits and commits. */
final readonly class ReleaseAdvisingLegalHoldCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(ReleaseAdvisingLegalHoldCommand|Command $command): void
    {
        /** @var ReleaseAdvisingLegalHoldCommand $m */
        $m = $command;
        $this->retention->releaseHold($m->hold, $m->version, $m->reason, $m->operation);
    }
}
