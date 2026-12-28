<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes, rechecks, locks, records the decision, audits and commits. */
final readonly class PlaceAdvisingLegalHoldCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(PlaceAdvisingLegalHoldCommand|Command $command): void
    {
        /** @var PlaceAdvisingLegalHoldCommand $m */
        $m = $command;
        $this->retention->placeHold($m->institutionalId, $m->reason, $m->operation);
    }
}
