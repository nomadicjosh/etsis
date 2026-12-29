<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\TermCensusService;

final readonly class SaveTermCensusDateCommandHandler implements CommandHandler
{
    public function __construct(private TermCensusService $census)
    {
    }

    public function handle(SaveTermCensusDateCommand|Command $command): void
    {
        /** @var SaveTermCensusDateCommand $command */
        $this->census->saveDate($command->term, $command->censusOn, $command->version);
    }
}
