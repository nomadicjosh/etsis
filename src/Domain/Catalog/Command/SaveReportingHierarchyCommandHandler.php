<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ReportingHierarchyService;

final readonly class SaveReportingHierarchyCommandHandler implements CommandHandler
{
    public function __construct(private ReportingHierarchyService $hierarchy)
    {
    }

    public function handle(SaveReportingHierarchyCommand|Command $command): void
    {
        /** @var SaveReportingHierarchyCommand $command */
        $this->hierarchy->save($command->group, $command->parent, $command->revision);
    }
}
