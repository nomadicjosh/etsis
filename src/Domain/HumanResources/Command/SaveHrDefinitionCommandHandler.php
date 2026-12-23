<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Enum\HrLibraryKind;
use Domain\HumanResources\JobDefinition;
use Domain\HumanResources\PayGrade;
use Domain\HumanResources\Service\HrLibraryService;

final readonly class SaveHrDefinitionCommandHandler implements CommandHandler
{
    public function __construct(
        private HrLibraryService $service,
    ) {
    }

    public function handle(SaveHrDefinitionCommand|Command $command): void
    {
        /** @var SaveHrDefinitionCommand $command */
        $value = $command->kind === HrLibraryKind::PayGrades
        ? new PayGrade(
            $command->id,
            $command->code,
            $command->title,
            $command->currency,
            $command->basis,
            (int) $command->minimumMinor,
            (int) $command->maximumMinor,
            $command->active
        )
        : new JobDefinition(
            $command->id,
            $command->code,
            $command->title,
            $command->currency,
            $command->basis,
            $command->active,
            $command->payGrade,
            $command->rateMinor,
            $command->weeklyMinutes
        );
        $this->service->save($value, $command->version);
    }
}
