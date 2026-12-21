<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;
use Domain\AcademicRecord\ValueObject\AcademicDateDecisionScope;
use Domain\AcademicRecord\ValueObject\AcademicDateKind;

final readonly class CommitAcademicDatesCommandHandler implements CommandHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    public function handle(CommitAcademicDatesCommand|Command $command): void
    {
        /** @var CommitAcademicDatesCommand $command */
        $c = $command;
        match ($c->scope) {
            AcademicDateDecisionScope::Chronology => $this->dates->commitChronology(
                $c->student,
                $c->section,
                $c->token,
            ),
            AcademicDateDecisionScope::Details => $this->dates->commitDetails(
                $c->student,
                $c->section,
                $c->token,
            ),
            AcademicDateDecisionScope::Completion => $this->dates->commit(
                $c->student,
                $c->section,
                $c->token,
            ),
            AcademicDateDecisionScope::Period => $this->dates->commit(
                $c->student,
                $c->section,
                $c->token,
                kind: AcademicDateKind::Period,
            ),
        };
    }
}
