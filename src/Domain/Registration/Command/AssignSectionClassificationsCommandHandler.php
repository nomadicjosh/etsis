<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionClassificationService;

final readonly class AssignSectionClassificationsCommandHandler implements CommandHandler
{
    public function __construct(private SectionClassificationService $sections)
    {
    }

    public function handle(AssignSectionClassificationsCommand|Command $command): void
    {
        /** @var AssignSectionClassificationsCommand $command */
        $this->sections->assign(
            $command->section,
            $command->method,
            $command->campus,
            $command->reportingGroup,
            $command->revision,
        );
    }
}
