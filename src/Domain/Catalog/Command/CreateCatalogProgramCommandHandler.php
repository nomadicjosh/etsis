<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogService;

final readonly class CreateCatalogProgramCommandHandler implements CommandHandler
{
    public function __construct(
        private CatalogService $catalog,
    ) {
    }

    public function handle(CreateCatalogProgramCommand|Command $command): void
    {
        /** @var CreateCatalogProgramCommand $command */
        $this->catalog->createProgram($command->code, $command->title, $command->id);
    }
}
