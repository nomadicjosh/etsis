<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\ClosedAttemptMarks;

final readonly class AttributeArchivedMarkCommandHandler implements CommandHandler
{
    public function __construct(private ClosedAttemptMarks $marks)
    {
    }

    public function handle(AttributeArchivedMarkCommand|Command $command): void
    {
        /** @var AttributeArchivedMarkCommand $command */
        $c = $command;
        $this->marks->attribute(
            $c->student,
            $c->section,
            $c->enrollment,
            $c->kind,
            $c->mark,
            $c->version,
            $c->operation,
            $c->sourceHash,
            $c->evidence,
            $c->reason,
            $c->verified,
            $c->attributionVersion,
            $c->target,
        );
    }
}
