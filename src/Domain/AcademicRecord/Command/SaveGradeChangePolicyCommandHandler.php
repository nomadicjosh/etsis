<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class SaveGradeChangePolicyCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    public function handle(SaveGradeChangePolicyCommand|Command $command): void
    {
        /** @var SaveGradeChangePolicyCommand $m */
        $m = $command;
        $this->ledger->saveGradeChangePolicy($m->mode, $m->revision);
    }
}
