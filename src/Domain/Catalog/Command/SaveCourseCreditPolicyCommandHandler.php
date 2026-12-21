<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveCourseCreditPolicyCommandHandler implements CommandHandler
{
    public function __construct(private CatalogEditor $editor)
    {
    }

    public function handle(SaveCourseCreditPolicyCommand|Command $command): void
    {
        /** @var SaveCourseCreditPolicyCommand $command */
        $this->editor->creditPolicy($command->course, $command->creditsMilli, $command->policy, $command->revision);
    }
}
