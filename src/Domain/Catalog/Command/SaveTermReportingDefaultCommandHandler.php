<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\TermReportingDefaultService;

final readonly class SaveTermReportingDefaultCommandHandler implements CommandHandler
{
    public function __construct(private TermReportingDefaultService $defaults)
    {
    }

    public function handle(SaveTermReportingDefaultCommand|Command $command): void
    {
        /** @var SaveTermReportingDefaultCommand $command */
        $this->defaults->save($command->term, $command->group, $command->revision);
    }
}
