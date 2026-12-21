<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;

final readonly class ResolveGradeChangeCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionalCreditLedger $ledger)
    {
    }

    public function handle(ResolveGradeChangeCommand|Command $command): void
    {
        /** @var ResolveGradeChangeCommand $m */
        $m = $command;
        $this->ledger->resolveGradeChange($m->id, $m->token);
    }
}
